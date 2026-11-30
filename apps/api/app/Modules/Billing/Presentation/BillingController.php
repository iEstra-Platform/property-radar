<?php

namespace App\Modules\Billing\Presentation;

use App\Modules\Billing\Domain\PaymentGateway;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BillingController
{
    public function plans(): JsonResponse
    {
        $rows = DB::table('billing_plans as p')->join('billing_plan_versions as v', 'v.plan_id', '=', 'p.id')->where('p.status', 'active')->whereNull('v.retired_at')->orderBy('p.name')->orderBy('v.interval')->get(['p.public_id as plan_id', 'p.code', 'p.name', 'p.description', 'v.public_id as price_id', 'v.interval', 'v.currency', 'v.amount_minor', 'v.trial_days', 'v.features']);

        return ApiResponse::success(['data' => $rows->map(function ($row) {
            $row->features = json_decode($row->features, true) ?: [];

            return $row;
        })]);
    }

    public function summary(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $subscription = DB::table('billing_subscriptions as s')->join('billing_plan_versions as v', 'v.id', '=', 's.plan_version_id')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('s.billing_account_id', $account->id)->orderByDesc('s.created_at')->first(['s.public_id', 's.status', 's.period_start', 's.period_end', 's.renewal_at', 's.cancel_at', 's.auto_renew_consent_at', 'p.name as plan_name', 'v.interval', 'v.amount_minor', 'v.currency', 'v.features']);
        if ($subscription) {
            $subscription->features = json_decode($subscription->features, true) ?: [];
        }

        return ApiResponse::success(['account' => ['id' => $account->public_id, 'kind' => $account->kind, 'name' => $account->name], 'subscription' => $subscription]);
    }

    public function checkout(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $input = $request->validate(['price_id' => ['required', 'ulid'], 'billing_account_id' => ['sometimes', 'ulid'], 'automatic_renewal_consent' => ['sometimes', 'accepted']]);
        $account = $this->account($request, $input['billing_account_id'] ?? null);
        $version = DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('v.public_id', $input['price_id'])->where('p.status', 'active')->whereNull('v.retired_at')->first(['v.*', 'p.name']);
        abort_unless($version && (int) $version->amount_minor > 0, 422, 'Select an available paid plan.');
        $invoiceId = DB::transaction(function () use ($account, $version, $request) {
            DB::table('billing_accounts')->where('id', $account->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('billing_subscriptions')->where('billing_account_id', $account->id)->whereIn('status', ['pending_activation', 'trialing', 'active', 'past_due', 'scheduled_cancellation'])->exists();
            abort_if($existing, 409, 'This billing account already has an active or pending subscription.');
            $subscriptionId = DB::table('billing_subscriptions')->insertGetId(['billing_account_id' => $account->id, 'plan_version_id' => $version->id, 'status' => 'pending_activation', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('billing_subscription_history')->insert(['subscription_id' => $subscriptionId, 'from_status' => null, 'to_status' => 'pending_activation', 'actor_user_id' => $request->user()->id, 'reason' => 'Customer initiated one-time hosted checkout.', 'created_at' => now()]);
            $id = DB::table('billing_invoices')->insertGetId(['invoice_number' => 'TEMP-'.Str::ulid(), 'billing_account_id' => $account->id, 'subscription_id' => $subscriptionId, 'plan_version_id' => $version->id, 'status' => 'open', 'currency' => $version->currency, 'subtotal_minor' => $version->amount_minor, 'total_minor' => $version->amount_minor, 'due_at' => now()->addHours(24), 'billing_snapshot' => json_encode(['plan_name' => $version->name, 'interval' => $version->interval, 'amount_minor' => (int) $version->amount_minor], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
            $number = 'PR-'.now('UTC')->format('Ym').'-'.str_pad((string) $id, 8, '0', STR_PAD_LEFT);
            DB::table('billing_invoices')->where('id', $id)->update(['invoice_number' => $number]);
            DB::table('billing_invoice_items')->insert(['invoice_id' => $id, 'description' => $version->name.' subscription ('.$version->interval.')', 'quantity' => 1, 'unit_amount_minor' => $version->amount_minor, 'amount_minor' => $version->amount_minor, 'snapshot' => json_encode(['plan_version_id' => $version->public_id], JSON_THROW_ON_ERROR)]);

            return $id;
        });
        $invoice = DB::table('billing_invoices')->where('id', $invoiceId)->first();
        $key = (string) Str::uuid();
        $attemptId = DB::table('billing_payment_attempts')->insertGetId(['invoice_id' => $invoiceId, 'provider' => 'paymongo', 'idempotency_key' => $key, 'status' => 'pending', 'expires_at' => now()->addHours(24), 'created_at' => now(), 'updated_at' => now()]);
        try {
            $checkout = $gateway->createCheckout([['name' => mb_substr($version->name.' subscription', 0, 120), 'amount' => (int) $version->amount_minor, 'currency' => $version->currency, 'quantity' => 1]], $invoice->invoice_number, $key);
        } catch (\Throwable $error) {
            DB::transaction(function () use ($invoiceId, $attemptId, $error) {
                $invoice = DB::table('billing_invoices')->where('id', $invoiceId)->lockForUpdate()->first();
                DB::table('billing_payment_attempts')->where('id', $attemptId)->update(['status' => 'failed', 'failure_reason' => preg_match('/^[a-z0-9_]+$/', $error->getMessage()) ? $error->getMessage() : 'checkout_unavailable', 'updated_at' => now()]);
                DB::table('billing_invoices')->where('id', $invoiceId)->update(['status' => 'void', 'updated_at' => now()]);
                if ($invoice?->subscription_id) {
                    DB::table('billing_subscriptions')->where('id', $invoice->subscription_id)->where('status', 'pending_activation')->update(['status' => 'cancelled', 'updated_at' => now()]);
                    DB::table('billing_subscription_history')->insert(['subscription_id' => $invoice->subscription_id, 'from_status' => 'pending_activation', 'to_status' => 'cancelled', 'reason' => 'Hosted checkout could not be created.', 'created_at' => now()]);
                }
            });
            throw $error;
        }
        DB::table('billing_payment_attempts')->where('id', $attemptId)->update(['provider_checkout_ref' => $checkout['id'], 'checkout_url' => $checkout['url'], 'updated_at' => now()]);

        return ApiResponse::success(['checkout_url' => $checkout['url'], 'invoice_number' => $invoice->invoice_number, 'message' => 'Complete payment on PayMongo. Your plan activates after verified payment confirmation.'], 201);
    }

    public function invoices(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $input = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        return ApiResponse::page(DB::table('billing_invoices')->where('billing_account_id', $account->id)->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(isset($input['per_page']) ? (int) $input['per_page'] : 25, ['public_id as id', 'invoice_number', 'status', 'currency', 'subtotal_minor', 'discount_minor', 'tax_minor', 'total_minor', 'billing_period_start', 'billing_period_end', 'due_at', 'paid_at', 'created_at']));
    }

    public function payments(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $input = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        return ApiResponse::page(DB::table('billing_transactions')->where('account_id', $account->id)->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(isset($input['per_page']) ? (int) $input['per_page'] : 25, ['public_id as id', 'provider', 'provider_transaction_ref', 'transaction_type', 'method_metadata', 'currency', 'gross_minor', 'gateway_fee_minor', 'settlement_minor', 'status', 'failure_reason', 'paid_at', 'created_at']));
    }

    public function cancel(Request $request, SecurityAudit $audit): JsonResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $account = $this->account($request);
        DB::transaction(function () use ($account, $request, $input, $audit) {
            $sub = DB::table('billing_subscriptions')->where('billing_account_id', $account->id)->whereIn('status', ['active', 'trialing'])->lockForUpdate()->first();
            abort_unless($sub !== null, 404);
            $next = $sub->period_end ? 'scheduled_cancellation' : 'cancelled';
            DB::table('billing_subscriptions')->where('id', $sub->id)->update(['status' => $next, 'cancel_requested_at' => now(), 'cancel_at' => $sub->period_end, 'updated_at' => now()]);
            DB::table('billing_subscription_history')->insert(['subscription_id' => $sub->id, 'from_status' => $sub->status, 'to_status' => $next, 'actor_user_id' => $request->user()->id, 'reason' => $input['reason'], 'created_at' => now()]);
            $audit->record($request->user(), 'billing.subscription_cancelled', 'subscription', $sub->public_id, ['status' => $sub->status], ['status' => $next], $input['reason']);
        });

        return ApiResponse::success(['message' => 'Cancellation request recorded. Any already completed billing period remains available until its end.']);
    }

    private function account(Request $request, ?string $publicId = null): object
    {
        if ($publicId) {
            return DB::table('billing_accounts as a')->join('organization_members as m', 'm.organization_id', '=', 'a.organization_id')->where('a.public_id', $publicId)->where('m.user_id', $request->user()->id)->where('m.role', 'owner')->select('a.*')->first() ?? abort(404);
        }
        $accountId = DB::table('billing_accounts')->where('owner_user_id', $request->user()->id)->value('id');
        if (! $accountId) {
            DB::table('billing_accounts')->insertOrIgnore(['owner_user_id' => $request->user()->id, 'kind' => 'personal', 'currency' => 'PHP', 'created_at' => now(), 'updated_at' => now()]);
            $accountId = DB::table('billing_accounts')->where('owner_user_id', $request->user()->id)->value('id');
        }

        return DB::table('billing_accounts')->where('id', $accountId)->firstOrFail();
    }
}
