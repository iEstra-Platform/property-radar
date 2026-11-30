<?php

namespace App\Modules\Administration\Presentation;

use App\Modules\Administration\Application\AdministrationQuery;
use App\Modules\Identity\Application\OrganizationAdministration;
use App\Modules\Identity\Application\UserAdministration;
use App\Modules\Identity\Infrastructure\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AdministrationController
{
    public function __construct(private AdministrationQuery $query, private UserAdministration $users, private OrganizationAdministration $organizations) {}

    public function index(Request $request, string $resource): JsonResponse
    {
        return match ($resource) {
            'users' => $this->query->users($request),'administrators' => $this->query->users($request, true),'organizations' => $this->query->organizations($request),'roles' => $this->query->roles($request),'verification-requests' => $this->query->verification($request),'account-activity' => $this->query->audit($request, true),'audit-logs' => $this->query->audit($request),default => abort(404)
        };
    }

    public function user(Request $request, string $id): JsonResponse
    {
        $user = User::query()->where('public_id', $id)->firstOrFail();
        Gate::authorize('view', $user);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000']]);
        $members = DB::table('organization_members as m')->join('organizations as o', 'o.id', '=', 'm.organization_id')->where('m.user_id', $user->id)->orderBy('m.id')->simplePaginate(25, ['o.public_id as id', 'o.name', 'm.role']);

        return ApiResponse::success(['id' => $user->public_id, 'name' => $user->name, 'email' => $user->email, 'status' => $user->status, 'email_verified_at' => $user->email_verified_at, 'mfa_enabled' => (bool) $user->two_factor_confirmed_at, 'can_manage' => Gate::allows('manage', $user), 'roles' => DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('user_id', $user->id)->limit(30)->get(['roles.public_id as id', 'roles.name']), 'organizations' => $members->items(), 'organizations_has_more' => $members->hasMorePages(), 'deletion_requests' => DB::table('account_deletion_requests')->where('user_id', $user->id)->where('status', 'pending')->limit(1)->get(['public_id as id', 'status', 'reason', 'created_at'])]);
    }

    public function userHistory(Request $request, string $id, string $section): JsonResponse
    {
        $user = User::query()->where('public_id', $id)->firstOrFail();
        Gate::authorize('view', $user);
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])]]);
        $organizationIds = DB::table('organization_members')->where('user_id', $user->id)->select('organization_id');
        $accounts = DB::table('billing_accounts')->where(function ($query) use ($user, $organizationIds) {
            $query->where('owner_user_id', $user->id)->orWhereIn('organization_id', $organizationIds);
        })->select('id');
        $query = match ($section) {
            'subscriptions' => DB::table('billing_subscriptions as s')->join('billing_plan_versions as v', 'v.id', '=', 's.plan_version_id')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->whereIn('s.billing_account_id', $accounts)->select(['s.public_id as id', 'p.name as plan', 'v.interval', 'v.amount_minor', 'v.currency', 's.status', 's.period_start', 's.period_end', 's.renewal_at', 's.created_at']),
            'payments' => DB::table('billing_transactions as t')->whereIn('t.account_id', $accounts)->select(['t.public_id as id', 't.provider', 't.provider_transaction_ref as reference', 't.transaction_type', 't.gross_minor', 't.gateway_fee_minor', 't.settlement_minor', 't.currency', 't.status', 't.paid_at', 't.created_at']),
            'invoices' => DB::table('billing_invoices as i')->whereIn('i.billing_account_id', $accounts)->select(['i.public_id as id', 'i.invoice_number', 'i.status', 'i.currency', 'i.subtotal_minor', 'i.discount_minor', 'i.tax_minor', 'i.total_minor', 'i.due_at', 'i.paid_at', 'i.created_at']),
            'usage' => DB::table('billing_usage as u')->join('billing_features as f', 'f.id', '=', 'u.feature_id')->whereIn('u.billing_account_id', $accounts)->select(['f.key as feature', 'f.type', 'f.period', 'u.period_key', 'u.used', 'u.updated_at']),
            default => abort(404),
        };
        $page = $query->orderByDesc($section === 'usage' ? 'updated_at' : 'created_at')->orderByDesc($section === 'usage' ? 'period_key' : 'id')->simplePaginate((int) ($data['per_page'] ?? 25), ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => ['request_id' => $request->attributes->get('request_id')], 'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => null, 'has_more' => $page->hasMorePages()]]);
    }

    public function userAction(Request $request, string $id, string $action): JsonResponse
    {
        $user = User::query()->where('public_id', $id)->firstOrFail();
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500'], 'role_ids' => [$action === 'roles' ? 'required' : 'sometimes', 'array', 'min:1', 'max:30'], 'role_ids.*' => ['ulid', 'distinct']]);
        match ($action) {
            'suspend' => $this->users->status($request->user(), $user, 'suspended', $data['reason']),'reactivate' => $this->users->status($request->user(), $user, 'active', $data['reason']),'revoke-sessions' => $this->users->sessions($request->user(), $user, $data['reason']),'roles' => $this->users->roles($request->user(), $user, $data['role_ids'], $data['reason']),default => abort(404)
        };

        return ApiResponse::success(['message' => 'User updated.']);
    }

    public function role(Request $request, string $id): JsonResponse
    {
        $role = DB::table('roles')->where('public_id', $id)->firstOrFail();

        return ApiResponse::success(['id' => $role->public_id, 'name' => $role->name, 'privileged' => $role->privileged, 'can_manage' => $this->users->canManageRole($request->user(), $role), 'is_owner' => $role->is_owner, 'permissions' => DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')->where('role_id', $role->id)->limit(100)->pluck('permissions.key'), 'available_permissions' => DB::table('permissions')->orderBy('key')->limit(100)->pluck('key')]);
    }

    public function updateRole(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'permissions' => ['required', 'array', 'max:100'], 'permissions.*' => ['string', 'max:100', 'distinct'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->users->permissions($request->user(), $id, $data['permissions'], $data['name'], $data['reason']);

        return ApiResponse::success(['message' => 'Role permissions updated.']);
    }

    public function organization(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->organizations->status($request->user(), $id, $data['status'], $data['reason']);

        return ApiResponse::success(['message' => 'Organization status updated.']);
    }

    public function review(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->organizations->review($request->user(), $id, $data['status'], $data['reason']);

        return ApiResponse::success(['message' => 'Verification review recorded.']);
    }
}
