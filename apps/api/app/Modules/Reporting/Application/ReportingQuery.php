<?php

namespace App\Modules\Reporting\Application;

use App\Support\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ReportingQuery
{
    /** @return array{from:CarbonImmutable,to:CarbonImmutable} */
    private function range(Request $request, int $maximumDays = 366): array
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $zone = 'Asia/Manila';
        $to = CarbonImmutable::parse($data['to'] ?? now($zone)->toDateString(), $zone)->startOfDay()->addDay();
        $from = CarbonImmutable::parse($data['from'] ?? $to->subDays(30)->toDateString(), $zone)->startOfDay();
        abort_if($from >= $to || $from->diffInDays($to) > $maximumDays, 422, "Select a date range of at most {$maximumDays} days.");

        return ['from' => $from->utc(), 'to' => $to->utc()];
    }

    public function overview(Request $request): JsonResponse
    {
        $range = $this->range($request);
        $from = $range['from'];
        $to = $range['to'];

        // Each query is an indexed aggregate over a bounded time range. No source rows are loaded into PHP.
        $users = DB::table('users')->selectRaw('COUNT(*) AS total_users, COUNT(*) FILTER (WHERE status = ?) AS active_users', ['active'])
            ->selectRaw('COUNT(*) FILTER (WHERE created_at >= ? AND created_at < ?) AS new_registrations', [$from, $to])
            ->selectRaw('COUNT(*) FILTER (WHERE email_verified_at IS NOT NULL) AS verified_users')
            ->selectRaw('COUNT(*) FILTER (WHERE status = ? AND created_at >= ? AND created_at < ?) AS registrations_in_range', ['active', $from, $to])->first();
        $activeUsers = (int) DB::table('account_sessions as s')->join('users as u', 'u.id', '=', 's.user_id')->where('u.status', 'active')->where('s.last_active_at', '>=', now()->subDays(30))->distinct('s.user_id')->count('s.user_id');

        $subscriptions = DB::table('billing_subscriptions')->selectRaw("COUNT(*) FILTER (WHERE status IN ('active','scheduled_cancellation','past_due')) AS active_subscriptions")
            ->selectRaw("COUNT(*) FILTER (WHERE status = 'trialing') AS trial_subscriptions")
            ->selectRaw("COUNT(*) FILTER (WHERE status = 'cancelled' AND updated_at >= ? AND updated_at < ?) AS cancelled_subscriptions", [$from, $to])->first();
        $financial = DB::table('billing_transactions')->where('provider', '<>', 'local_demo')->where('status', 'confirmed')->where('paid_at', '>=', $from)->where('paid_at', '<', $to)
            ->selectRaw("COALESCE(SUM(gross_minor) FILTER (WHERE transaction_type = 'charge'),0) AS gross_collections_minor")
            ->selectRaw("COALESCE(SUM(gross_minor) FILTER (WHERE transaction_type = 'chargeback'),0) AS chargebacks_minor")
            ->selectRaw("COALESCE(SUM(gateway_fee_minor) FILTER (WHERE transaction_type = 'charge'),0) AS gateway_fees_minor")
            ->selectRaw("COALESCE(SUM(settlement_minor) FILTER (WHERE transaction_type = 'charge'),0) AS recorded_net_settlements_minor")
            ->selectRaw("COUNT(*) FILTER (WHERE transaction_type = 'charge') AS confirmed_charges")->first();
        $refunds = DB::table('billing_refunds')->where('status', 'succeeded')->where('updated_at', '>=', $from)->where('updated_at', '<', $to)->sum('amount_minor');
        $invoice = DB::table('billing_invoices')->where('status', 'open')->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('demo_seed_records as demo')->where('demo.resource', 'billing_invoices')->where('demo.created_by_batch', true)->whereColumn('demo.record_id', 'billing_invoices.public_id'))->where(function (Builder $q) use ($to) {
            $q->whereNull('due_at')->orWhere('due_at', '<', $to);
        })->sum('total_minor');
        $failedPayments = DB::table('billing_payment_attempts')->where('provider', '<>', 'local_demo')->where('status', 'failed')->where('updated_at', '>=', $from)->where('updated_at', '<', $to)->count();

        $catalog = DB::table('property_listings')->selectRaw("COUNT(*) FILTER (WHERE status = 'published') AS published_listings")
            ->selectRaw("COUNT(*) FILTER (WHERE status = 'pending_verification') AS pending_listing_verifications")->first();
        $condo = DB::table('condo_developments')->selectRaw('COUNT(*) FILTER (WHERE is_published = true) AS published_developments')->first();
        $condoVerifications = DB::table('condo_source_references')->where('claim_type', 'marketing')->whereNull('verified_at')->count();
        $ingestion = DB::table('ingestion_runs')->selectRaw("COUNT(*) FILTER (WHERE status = 'failed' AND created_at >= ? AND created_at < ?) AS failed_runs", [$from, $to])->first();
        $ai = DB::table('ingestion_ai_usage')->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to)
            ->selectRaw('COALESCE(SUM(request_count),0) AS requests, COALESCE(SUM(input_tokens + output_tokens),0) AS tokens, COALESCE(SUM(estimated_cost_minor),0) AS estimated_cost_minor')->first();

        $registrations = DB::table('users')->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->selectRaw("date_trunc('day', created_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Manila')::date AS day, COUNT(*) AS count")
            ->groupBy('day')->orderBy('day')->get();

        return ApiResponse::success([
            'range' => ['from' => $from->toDateString(), 'to' => $to->subDay()->toDateString()],
            'freshness' => now()->toIso8601String(),
            'users' => ['total' => (int) $users->total_users, 'active_accounts' => (int) $users->active_users, 'active_in_last_30_days' => $activeUsers, 'verified' => (int) $users->verified_users, 'new_registrations' => (int) $users->new_registrations],
            'subscriptions' => ['active' => (int) $subscriptions->active_subscriptions, 'trialing' => (int) $subscriptions->trial_subscriptions, 'cancelled_in_range' => (int) $subscriptions->cancelled_subscriptions,
                'mrr_minor' => null, 'arr_minor' => null, 'recurring_commitments' => null,
                'mrr_definition' => 'Unavailable: the current billing flow supports manual one-time renewal and does not establish recurring payment commitments.'],
            'financial' => ['gross_collections_minor' => (int) $financial->gross_collections_minor, 'refunds_minor' => (int) $refunds, 'chargebacks_minor' => (int) $financial->chargebacks_minor,
                'gateway_fees_minor' => (int) $financial->gateway_fees_minor, 'net_collections_minor' => (int) $financial->gross_collections_minor - (int) $refunds - (int) $financial->chargebacks_minor,
                'recorded_net_settlements_minor' => (int) $financial->recorded_net_settlements_minor, 'outstanding_invoices_minor' => (int) $invoice,
                'failed_payment_attempts' => (int) $failedPayments, 'confirmed_charges' => (int) $financial->confirmed_charges,
                'fee_definition' => 'Fees are summed only where the provider supplied a confirmed fee; NULL fees remain unknown. Net settlements are transaction settlement amounts when recorded.'],
            'catalog' => ['published_listings' => (int) $catalog->published_listings, 'pending_listing_verifications' => (int) $catalog->pending_listing_verifications, 'published_developments' => (int) $condo->published_developments, 'unverified_condo_source_claims' => (int) $condoVerifications],
            'operations' => ['failed_ingestion_runs' => (int) $ingestion->failed_runs, 'ai_requests' => (int) $ai->requests, 'ai_tokens' => (int) $ai->tokens, 'ai_estimated_cost_minor' => (int) $ai->estimated_cost_minor],
            'registrations_by_day' => $registrations,
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])],
            'q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['pending', 'confirmed', 'failed', 'reversed'])],
            'provider' => ['nullable', 'string', 'max:40'], 'transaction_type' => ['nullable', Rule::in(['charge', 'refund', 'chargeback', 'adjustment'])],
            'organization_id' => ['nullable', 'ulid'], 'customer_id' => ['nullable', 'ulid'], 'plan_id' => ['nullable', 'ulid'], 'payment_method' => ['nullable', 'string', 'max:40'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sort' => ['nullable', Rule::in(['paid_at', 'gross_minor', 'status', 'provider'])], 'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $range = $this->range($request);
        $query = DB::table('billing_transactions as t')->join('billing_accounts as a', 'a.id', '=', 't.account_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.owner_user_id')->leftJoin('organizations as o', 'o.id', '=', 'a.organization_id')
            ->leftJoin('billing_invoices as i', 'i.id', '=', 't.invoice_id')->leftJoin('billing_plan_versions as v', 'v.id', '=', 't.plan_version_id')
            ->leftJoin('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('t.created_at', '>=', $range['from'])->where('t.created_at', '<', $range['to']);
        if (! empty($data['status'])) {
            $query->where('t.status', $data['status']);
        }
        if (! empty($data['provider'])) {
            $query->where('t.provider', $data['provider']);
        }
        if (! empty($data['transaction_type'])) {
            $query->where('t.transaction_type', $data['transaction_type']);
        }
        if (! empty($data['organization_id'])) {
            $query->where('o.public_id', $data['organization_id']);
        }
        if (! empty($data['customer_id'])) {
            $query->where('u.public_id', $data['customer_id']);
        }
        if (! empty($data['plan_id'])) {
            $query->where('p.public_id', $data['plan_id']);
        }
        if (! empty($data['payment_method'])) {
            $query->where('t.method_metadata->type', $data['payment_method']);
        }
        if (! empty($data['q'])) {
            $like = '%'.addcslashes($data['q'], '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('t.provider_transaction_ref', 'ilike', $like)->orWhere('u.name', 'ilike', $like)->orWhere('u.email', 'ilike', $like)->orWhere('o.name', 'ilike', $like)->orWhere('i.invoice_number', 'ilike', $like));
        }
        $sortColumns = ['paid_at' => 't.paid_at', 'gross_minor' => 't.gross_minor', 'status' => 't.status', 'provider' => 't.provider'];
        $sort = $sortColumns[$data['sort'] ?? ''] ?? 't.created_at';
        $direction = $data['direction'] ?? 'desc';
        $page = $query->select(['t.public_id as id', 't.provider_transaction_ref as reference', 'u.name as customer', 'u.email as customer_email', 'o.name as organization', 'i.invoice_number', 'p.name as plan', 't.provider', 't.method_metadata', 't.transaction_type', 't.gross_minor', 't.gateway_fee_minor', 't.settlement_minor', 't.currency', 't.status', 't.paid_at', 't.created_at'])->selectRaw("concat_ws(' ', t.method_metadata->>'brand', t.method_metadata->>'type') AS payment_method")
            ->orderBy($sort, $direction)->orderBy('t.id', $direction)->simplePaginate((int) ($data['per_page'] ?? 25), ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => ['request_id' => $request->attributes->get('request_id')], 'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => null, 'has_more' => $page->hasMorePages()]]);
    }

    public function transaction(string $id): JsonResponse
    {
        $transaction = DB::table('billing_transactions as t')->join('billing_accounts as a', 'a.id', '=', 't.account_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.owner_user_id')->leftJoin('organizations as o', 'o.id', '=', 'a.organization_id')
            ->leftJoin('billing_invoices as i', 'i.id', '=', 't.invoice_id')->leftJoin('billing_subscriptions as s', 's.id', '=', 't.subscription_id')
            ->where('t.public_id', $id)->first(['t.id as internal_id', 't.provider_transaction_ref', 't.provider', 't.method_metadata', 't.transaction_type', 't.gross_minor', 't.gateway_fee_minor', 't.tax_minor', 't.settlement_minor', 't.currency', 't.status', 't.failure_reason', 't.paid_at', 't.created_at', 'u.public_id as customer_id', 'u.name as customer', 'u.email as customer_email', 'o.public_id as organization_id', 'o.name as organization', 'i.id as invoice_internal_id', 'i.public_id as invoice_id', 'i.invoice_number', 'i.status as invoice_status', 'i.total_minor as invoice_total_minor', 'i.paid_at as invoice_paid_at', 's.public_id as subscription_id', 's.status as subscription_status']);
        abort_unless($transaction !== null, 404);
        $attempts = DB::table('billing_payment_attempts')->where('invoice_id', $transaction->invoice_internal_id)->orderByDesc('id')->limit(50)->get(['public_id as id', 'provider', 'provider_checkout_ref', 'status', 'failure_reason', 'created_at']);
        $refunds = DB::table('billing_refunds as r')->where('r.transaction_id', $transaction->internal_id)->orderByDesc('r.id')->limit(50)->get(['r.public_id as id', 'r.provider_ref', 'r.amount_minor', 'r.status', 'r.reason', 'r.created_at']);
        $audit = DB::table('audit_events')->where('target_type', 'billing_transaction')->where('target_id', $id)->orderByDesc('id')->limit(50)->get(['public_id as id', 'action', 'occurred_at', 'reason', 'request_id']);
        $reconciliation = DB::table('billing_reconciliation_exceptions')->where('transaction_id', $transaction->internal_id)->orderByDesc('id')->limit(50)->get(['id', 'category', 'status', 'reviewed_at', 'reason', 'created_at']);
        unset($transaction->internal_id, $transaction->invoice_internal_id);

        return ApiResponse::success(['transaction' => $transaction, 'attempts' => $attempts, 'refunds' => $refunds, 'reconciliation_exceptions' => $reconciliation, 'audit' => $audit, 'webhook_event_references' => []]);
    }
}
