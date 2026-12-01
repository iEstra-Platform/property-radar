<?php

namespace App\Modules\Billing\Presentation;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class BillingAdministrationController
{
    public function index(Request $request, string $resource): JsonResponse
    {
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])], 'q' => ['sometimes', 'string', 'max:120'], 'status' => ['sometimes', 'string', 'max:24'], 'sort' => ['sometimes', 'string', 'max:40'], 'direction' => ['sometimes', Rule::in(['asc', 'desc'])], 'filter_field' => ['sometimes', 'string', 'max:40'], 'filter_value' => ['sometimes', 'string', 'max:120'], 'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $sortable = [
            'plans' => ['name' => 'p.name', 'amount_minor' => 'v.amount_minor', 'version' => 'v.version', 'status' => 'p.status'],
            'plan-versions' => ['plan_name' => 'p.name', 'version' => 'v.version', 'amount_minor' => 'v.amount_minor', 'published_at' => 'v.published_at'],
            'features' => ['key' => 'billing_features.key', 'type' => 'billing_features.type', 'period' => 'billing_features.period'],
            'grants' => ['plan_name' => 'p.name', 'starts_at' => 'g.starts_at', 'ends_at' => 'g.ends_at'],
            'accounts' => ['kind' => 'billing_accounts.kind', 'name' => 'billing_accounts.name', 'status' => 'billing_accounts.status', 'created_at' => 'billing_accounts.created_at'],
            'subscriptions' => ['plan_name' => 'p.name', 'amount_minor' => 'v.amount_minor', 'status' => 's.status', 'renewal_at' => 's.renewal_at', 'period_end' => 's.period_end'],
            'invoices' => ['invoice_number' => 'i.invoice_number', 'status' => 'i.status', 'total_minor' => 'i.total_minor', 'paid_at' => 'i.paid_at'],
            'payments' => ['provider' => 't.provider', 'provider_transaction_ref' => 't.provider_transaction_ref', 'status' => 't.status', 'gross_minor' => 't.gross_minor', 'paid_at' => 't.paid_at'],
            'refunds' => ['provider_ref' => 'r.provider_ref', 'status' => 'r.status', 'amount_minor' => 'r.amount_minor', 'created_at' => 'r.created_at'],
            'webhook-events' => ['event_type' => 'event_type', 'status' => 'status', 'received_at' => 'received_at', 'processed_at' => 'processed_at'],
            'reconciliation-exceptions' => ['category' => 'category', 'status' => 'status', 'created_at' => 'billing_reconciliation_exceptions.created_at'],
        ];
        $filterable = [
            'plans' => ['name' => 'p.name', 'code' => 'p.code', 'status' => 'p.status'],
            'plan-versions' => ['plan_name' => 'p.name', 'interval' => 'v.interval'],
            'features' => ['key' => 'billing_features.key', 'type' => 'billing_features.type', 'period' => 'billing_features.period'],
            'grants' => ['plan_name' => 'p.name'],
            'accounts' => ['kind' => 'billing_accounts.kind', 'name' => 'billing_accounts.name', 'status' => 'billing_accounts.status'],
            'subscriptions' => ['plan_name' => 'p.name', 'status' => 's.status'],
            'invoices' => ['invoice_number' => 'i.invoice_number', 'status' => 'i.status'],
            'payments' => ['provider_transaction_ref' => 't.provider_transaction_ref', 'status' => 't.status'],
            'refunds' => ['provider_ref' => 'r.provider_ref', 'status' => 'r.status'],
            'webhook-events' => ['event_type' => 'event_type', 'status' => 'status'],
            'reconciliation-exceptions' => ['category' => 'category', 'status' => 'status'],
        ];
        $query = match ($resource) {
            'plans' => DB::table('billing_plans as p')->leftJoin('billing_plan_versions as v', function ($join) {
                $join->on('v.plan_id', '=', 'p.id')->whereNull('v.retired_at');
            })->selectRaw("concat(p.public_id, '-', coalesce(v.interval,'none')) as id, p.public_id as plan_id, p.code, p.name, p.status, v.public_id as price_id, v.interval, v.currency, v.amount_minor, v.version, v.features, p.created_at")
                ->selectSub(DB::table('billing_subscriptions as s')->join('billing_plan_versions as pv', 'pv.id', '=', 's.plan_version_id')->whereColumn('pv.plan_id', 'p.id')->whereIn('s.status', ['active', 'past_due', 'scheduled_cancellation'])->selectRaw('COUNT(*)'), 'active_subscriber_count')
                ->selectSub(DB::table('billing_transactions as t')->join('billing_plan_versions as pv', 'pv.id', '=', 't.plan_version_id')->whereColumn('pv.plan_id', 'p.id')->where('t.provider', '<>', 'local_demo')->where('t.status', 'confirmed')->where('t.transaction_type', 'charge')->selectRaw('COALESCE(SUM(t.gross_minor),0)'), 'confirmed_gross_collections_minor'),
            'plan-versions' => DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->select(['v.public_id as id', 'p.name as plan_name', 'v.version', 'v.interval', 'v.currency', 'v.amount_minor', 'v.trial_days', 'v.grace_days', 'v.features', 'v.published_at as created_at']),
            'features' => DB::table('billing_features')->select(['key as id', 'key', 'type', 'period', 'description', 'created_at']),
            'grants' => DB::table('billing_entitlement_grants as g')->join('billing_accounts as a', 'a.id', '=', 'g.account_id')->join('billing_plan_versions as v', 'v.id', '=', 'g.plan_version_id')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->select(['g.public_id as id', 'a.public_id as account_id', 'p.name as plan_name', 'g.reason', 'g.starts_at', 'g.ends_at', 'g.revoked_at', 'g.created_at']),
            'accounts' => DB::table('billing_accounts')->select(['public_id as id', 'kind', 'name', 'currency', 'status', 'created_at']),
            'subscriptions' => DB::table('billing_subscriptions as s')->join('billing_accounts as a', 'a.id', '=', 's.billing_account_id')->join('billing_plan_versions as v', 'v.id', '=', 's.plan_version_id')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->select(['s.public_id as id', 'a.public_id as account_id', 'p.name as plan_name', 'v.interval', 'v.amount_minor', 's.status', 's.period_start', 's.period_end', 's.renewal_at', 's.created_at']),
            'invoices' => DB::table('billing_invoices as i')->join('billing_accounts as a', 'a.id', '=', 'i.billing_account_id')->select(['i.public_id as id', 'i.invoice_number', 'a.public_id as account_id', 'i.status', 'i.currency', 'i.total_minor', 'i.due_at', 'i.paid_at', 'i.created_at']),
            'payments' => DB::table('billing_transactions as t')->join('billing_accounts as a', 'a.id', '=', 't.account_id')->select(['t.public_id as id', 'a.public_id as account_id', 't.provider', 't.provider_transaction_ref', 't.transaction_type', 't.method_metadata', 't.currency', 't.gross_minor', 't.gateway_fee_minor', 't.settlement_minor', 't.status', 't.paid_at', 't.created_at']),
            'refunds' => DB::table('billing_refunds as r')->join('billing_transactions as t', 't.id', '=', 'r.transaction_id')->select(['r.public_id as id', 't.public_id as transaction_id', 'r.provider_ref', 'r.amount_minor', 'r.status', 'r.reason', 'r.created_at', 'r.updated_at']),
            'webhook-events' => DB::table('billing_webhook_events')->select(['provider_event_id as id', 'environment', 'event_type', 'status', 'attempts', 'received_at', 'processed_at', 'failure_code']),
            'reconciliation-exceptions' => DB::table('billing_reconciliation_exceptions')->select(['id', 'run_id', 'transaction_id', 'category', 'details', 'status', 'reviewed_at', 'reason', 'created_at']),
            default => abort(404),
        };
        if (isset($input['status'])) {
            $statusField = $filterable[$resource]['status'] ?? null;
            abort_unless($statusField !== null, 422);
            $query->where($statusField, $input['status']);
        }
        if (isset($input['q'])) {
            $field = match ($resource) {
                'plans' => 'p.name','plan-versions' => 'p.name','features' => 'key','grants' => 'p.name','accounts' => 'billing_accounts.name','subscriptions' => 'p.name','invoices' => 'i.invoice_number','payments' => 't.provider_transaction_ref','refunds' => 'r.provider_ref','webhook-events' => 'provider_event_id','reconciliation-exceptions' => 'category'
            };
            $query->where($field, 'ilike', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $input['q']).'%');
        }
        if (isset($input['filter_field'])) {
            $field = $filterable[$resource][$input['filter_field']] ?? null;
            abort_unless($field && isset($input['filter_value']), 422);
            $operator = $input['filter_field'] === 'status' || $input['filter_field'] === 'type' || $input['filter_field'] === 'period' || $input['filter_field'] === 'interval' ? '=' : 'ilike';
            $value = $operator === '=' ? $input['filter_value'] : '%'.str_replace(['%', '_'], ['\\%', '\\_'], $input['filter_value']).'%';
            $query->where($field, $operator, $value);
        }
        $sortField = $sortable[$resource][$input['sort'] ?? ''] ?? null;
        abort_if(isset($input['sort']) && ! $sortField, 422);
        $dateField = match ($resource) {
            'plans' => 'p.created_at','plan-versions' => 'v.published_at','features' => 'billing_features.created_at','grants' => 'g.created_at','accounts' => 'billing_accounts.created_at','subscriptions' => 's.created_at','invoices' => 'i.created_at','payments' => 't.created_at','refunds' => 'r.created_at','webhook-events' => 'received_at','reconciliation-exceptions' => 'billing_reconciliation_exceptions.created_at'
        };
        $idField = match ($resource) {
            'plans' => 'p.id','plan-versions' => 'v.id','features' => 'billing_features.key','grants' => 'g.id','accounts' => 'billing_accounts.id','subscriptions' => 's.id','invoices' => 'i.id','payments' => 't.id','refunds' => 'r.id','webhook-events' => 'provider_event_id','reconciliation-exceptions' => 'billing_reconciliation_exceptions.id'
        };
        if (isset($input['from'])) {
            $query->where($dateField, '>=', $input['from'].' 00:00:00+00');
        }
        if (isset($input['to'])) {
            $query->where($dateField, '<', now()->parse($input['to'])->addDay()->toDateString().' 00:00:00+00');
        }

        $page = $query->orderBy($sortField ?? $dateField, $input['direction'] ?? 'desc')->orderByDesc($idField)->simplePaginate((int) ($input['per_page'] ?? 25), ['*'], 'page', (int) ($input['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => ['request_id' => $request->attributes->get('request_id')], 'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => null, 'has_more' => $page->hasMorePages()]]);
    }

    public function changePrice(Request $request, string $plan, SecurityAudit $audit): JsonResponse
    {
        $input = $request->validate(['interval' => ['required', Rule::in(['month', 'year'])], 'amount_minor' => ['required', 'integer', 'min:0', 'max:900000000000000'], 'trial_days' => ['sometimes', 'integer', 'min:0', 'max:90'], 'grace_days' => ['sometimes', 'integer', 'min:0', 'max:60'], 'features' => ['required', 'array', 'max:100'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $price = DB::transaction(function () use ($plan, $input, $request, $audit) {
            $row = DB::table('billing_plans')->where('public_id', $plan)->lockForUpdate()->firstOrFail();
            $old = DB::table('billing_plan_versions')->where('plan_id', $row->id)->where('interval', $input['interval'])->whereNull('retired_at')->lockForUpdate()->first();
            if ($old) {
                DB::table('billing_plan_versions')->where('id', $old->id)->update(['retired_at' => now()]);
            }
            $version = (int) DB::table('billing_plan_versions')->where('plan_id', $row->id)->max('version') + 1;
            $id = DB::table('billing_plan_versions')->insertGetId(['plan_id' => $row->id, 'version' => $version, 'currency' => 'PHP', 'interval' => $input['interval'], 'amount_minor' => $input['amount_minor'], 'trial_days' => $input['trial_days'] ?? 0, 'grace_days' => $input['grace_days'] ?? 0, 'features' => json_encode($input['features'], JSON_THROW_ON_ERROR), 'published_at' => now()]);
            $audit->record($request->user(), 'billing.plan_price_published', 'billing_plan', $row->public_id, ['price_minor' => $old?->amount_minor], ['price_minor' => $input['amount_minor'], 'interval' => $input['interval'], 'version' => $version], $input['reason']);

            return DB::table('billing_plan_versions')->where('id', $id)->first(['public_id', 'version', 'interval', 'currency', 'amount_minor', 'published_at']);
        });

        return ApiResponse::success(['price' => $price], 201);
    }

    public function updatePlan(Request $request, string $plan, SecurityAudit $audit): JsonResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:120'], 'description' => ['sometimes', 'string', 'max:500'], 'status' => ['required', Rule::in(['active', 'inactive', 'retired'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($input, $plan, $request, $audit) {
            $row = DB::table('billing_plans')->where('public_id', $plan)->lockForUpdate()->firstOrFail();
            DB::table('billing_plans')->where('id', $row->id)->update(['name' => $input['name'], 'description' => $input['description'] ?? $row->description, 'status' => $input['status'], 'updated_at' => now()]);
            $audit->record($request->user(), 'billing.plan_updated', 'billing_plan', $row->public_id, ['name' => $row->name, 'status' => $row->status], ['name' => $input['name'], 'status' => $input['status']], $input['reason']);
        });

        return ApiResponse::success(['message' => 'Plan settings updated. Existing price versions and invoices are preserved.']);
    }

    public function grant(Request $request, string $account, SecurityAudit $audit): JsonResponse
    {
        $input = $request->validate(['plan_version_id' => ['required', 'ulid'], 'starts_at' => ['sometimes', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $grant = DB::transaction(function () use ($input, $account, $request, $audit) {
            $accountRow = DB::table('billing_accounts')->where('public_id', $account)->lockForUpdate()->firstOrFail();
            $version = DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('v.public_id', $input['plan_version_id'])->where('p.status', 'active')->first(['v.id', 'v.public_id']);
            abort_unless($version !== null, 404);
            $id = DB::table('billing_entitlement_grants')->insertGetId(['account_id' => $accountRow->id, 'plan_version_id' => $version->id, 'granted_by' => $request->user()->id, 'reason' => $input['reason'], 'starts_at' => $input['starts_at'] ?? now(), 'ends_at' => $input['ends_at'] ?? null, 'created_at' => now()]);
            $row = DB::table('billing_entitlement_grants')->where('id', $id)->first(['public_id', 'starts_at', 'ends_at']);
            $audit->record($request->user(), 'billing.entitlement_granted', 'billing_account', $accountRow->public_id, [], ['plan_version_id' => $version->public_id], $input['reason']);

            return $row;
        });

        return ApiResponse::success(['grant' => $grant], 201);
    }

    public function revokeGrant(Request $request, string $grant, SecurityAudit $audit): JsonResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($grant, $input, $request, $audit) {
            $row = DB::table('billing_entitlement_grants as g')->join('billing_accounts as a', 'a.id', '=', 'g.account_id')->where('g.public_id', $grant)->lockForUpdate()->first(['g.id', 'g.public_id', 'g.revoked_at', 'a.public_id as account_id']);
            abort_unless($row !== null, 404);
            abort_if($row->revoked_at !== null, 409, 'This entitlement grant has already been revoked.');
            DB::table('billing_entitlement_grants')->where('id', $row->id)->update(['revoked_at' => now()]);
            $audit->record($request->user(), 'billing.entitlement_revoked', 'billing_entitlement_grant', $row->public_id, ['revoked_at' => null], ['revoked_at' => now()->toIso8601String()], $input['reason']);
        });

        return ApiResponse::success(['message' => 'Entitlement grant revoked.']);
    }
}
