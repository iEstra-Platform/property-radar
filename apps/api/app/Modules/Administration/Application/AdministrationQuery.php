<?php

namespace App\Modules\Administration\Application;

use App\Support\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AdministrationQuery
{
    /** @param list<string> $sorts
     * @return array<string,mixed> */
    public function parameters(Request $request, array $sorts): array
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])], 'q' => ['nullable', 'string', 'max:120'], 'filter_field' => ['nullable', Rule::in(['name', 'email', 'action', 'organization_name'])], 'sort' => ['nullable', Rule::in($sorts)], 'direction' => ['nullable', Rule::in(['asc', 'desc'])], 'status' => ['nullable', Rule::in(['active', 'suspended', 'deactivated', 'pending', 'approved', 'rejected', 'unverified', 'verified'])], 'verified' => ['nullable', Rule::in(['yes', 'no'])], 'organization_id' => ['nullable', 'ulid'], 'user_id' => ['nullable', 'ulid'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'action' => ['nullable', 'string', 'max:100'], 'cursor' => ['nullable', 'string', 'max:2048']]);

        return $data + ['page' => 1, 'per_page' => 25, 'q' => '', 'direction' => 'desc'];
    }

    /** @param array<string,mixed> $data
     * @param array<string,string> $sorts */
    private function order(Builder $query, array $data, array $sorts, string $default, string $id): void
    {
        $sort = $sorts[$data['sort'] ?? ''] ?? $default;
        $query->orderBy($sort, $data['direction']);
        if ($sort !== $id) {
            $query->orderBy($id, $data['direction']);
        }
    }

    public function users(Request $request, bool $administrators = false): JsonResponse
    {
        $sorts = ['name' => 'u.name', 'email' => 'u.email', 'status' => 'u.status', 'created_at' => 'u.created_at'];
        $data = $this->parameters($request, array_keys($sorts));
        $query = DB::table('users as u')->select(['u.public_id as id', 'u.name', 'u.email', 'u.status', 'u.email_verified_at', 'u.created_at']);
        $query->selectSub(DB::table('organization_members as m')->whereColumn('m.user_id', 'u.id')->selectRaw('COUNT(*)'), 'organization_count');
        $query->selectSub(DB::table('user_roles as ur')->join('roles as r', 'r.id', '=', 'ur.role_id')->whereColumn('ur.user_id', 'u.id')->selectRaw("string_agg(r.name, ', ' ORDER BY r.name)"), 'role_names');
        if ($administrators) {
            $query->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('user_roles as ur')->join('roles as r', 'r.id', '=', 'ur.role_id')->whereColumn('ur.user_id', 'u.id')->where('r.privileged', true));
        }
        if ($data['q'] !== '') {
            $q = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $data['q']).'%';
            if (($data['filter_field'] ?? '') === 'name') {
                $query->where('u.name', 'ilike', $q);
            } elseif (($data['filter_field'] ?? '') === 'email') {
                $query->where('u.email', 'ilike', $q);
            } else {
                $query->where(fn (Builder $sub) => $sub->where('u.name', 'ilike', $q)->orWhere('u.email', 'ilike', $q));
            }
        }
        if (! empty($data['status'])) {
            $query->where('u.status', $data['status']);
        }
        if (! empty($data['verified'])) {
            $data['verified'] === 'yes' ? $query->whereNotNull('u.email_verified_at') : $query->whereNull('u.email_verified_at');
        }
        if (! empty($data['organization_id'])) {
            $query->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('organization_members as m')->join('organizations as o', 'o.id', '=', 'm.organization_id')->whereColumn('m.user_id', 'u.id')->where('o.public_id', $data['organization_id']));
        }
        $this->order($query, $data, $sorts, 'u.created_at', 'u.id');

        return $this->offset($query, $data);
    }

    public function organizations(Request $request): JsonResponse
    {
        $sorts = ['name' => 'o.name', 'status' => 'o.status', 'created_at' => 'o.created_at', 'verification_status' => 'o.verification_status'];
        $data = $this->parameters($request, array_keys($sorts));
        $query = DB::table('organizations as o')->join('users as u', 'u.id', '=', 'o.owner_id')->select(['o.public_id as id', 'o.name', 'o.type', 'o.status', 'o.verification_status', 'o.created_at', 'u.name as owner_name']);
        if ($data['q'] !== '') {
            $query->where('o.name', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        if (! empty($data['status'])) {
            $query->where('o.status', $data['status']);
        }
        if (! empty($data['user_id'])) {
            $query->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('organization_members as m')->join('users as member', 'member.id', '=', 'm.user_id')->whereColumn('m.organization_id', 'o.id')->where('member.public_id', $data['user_id']));
        }
        $this->order($query, $data, $sorts, 'o.created_at', 'o.id');

        return $this->offset($query, $data);
    }

    public function roles(Request $request): JsonResponse
    {
        $data = $this->parameters($request, ['name', 'assignment_rank']);
        $query = DB::table('roles')->select(['public_id as id', 'name', 'key', 'assignment_rank', 'privileged', 'is_owner']);
        $query->selectRaw('?::boolean OR (is_owner = false AND assignment_rank < ?) as assignable', [$request->user()->isOwner(), $request->user()->assignmentRank()]);
        if ($data['q'] !== '') {
            $query->where('name', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        $this->order($query, $data, ['name' => 'name', 'assignment_rank' => 'assignment_rank'], 'assignment_rank', 'roles.id');

        return $this->offset($query, $data);
    }

    public function verification(Request $request): JsonResponse
    {
        $data = $this->parameters($request, ['created_at', 'status']);
        $query = DB::table('verification_requests as v')->join('organizations as o', 'o.id', '=', 'v.organization_id')->select(['v.public_id as id', 'o.name as organization_name', 'o.public_id as organization_id', 'v.statement', 'v.status', 'v.review_reason', 'v.reviewed_at', 'v.created_at']);
        if (! empty($data['status'])) {
            $query->where('v.status', $data['status']);
        }
        if ($data['q'] !== '') {
            $query->where('o.name', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        $this->order($query, $data, ['created_at' => 'v.created_at', 'status' => 'v.status'], 'v.created_at', 'v.id');

        return $this->offset($query, $data);
    }

    public function audit(Request $request, bool $activity = false): JsonResponse
    {
        $data = $this->parameters($request, []);
        $start = CarbonImmutable::parse($data['from'] ?? now('Asia/Manila')->subDays(13)->toDateString(), 'Asia/Manila')->startOfDay();
        $end = CarbonImmutable::parse($data['to'] ?? now('Asia/Manila')->toDateString(), 'Asia/Manila')->addDay()->startOfDay();
        abort_if($start->diffInDays($end) > 31 || $end <= $start, 422, 'Select a date range of at most 31 days.');
        $query = DB::table('audit_events as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->where('a.occurred_at', '>=', $start->utc())->where('a.occurred_at', '<', $end->utc());
        if (! empty($data['action'])) {
            $query->where('a.action', $data['action']);
        }
        if ($data['q'] !== '') {
            $query->where('a.action', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        if ($activity) {
            $query->where('a.target_type', 'user');
        }
        $query->select(['a.id', 'a.public_id', 'u.public_id as actor_id', 'u.name as actor', 'a.action', 'a.target_type', 'a.target_id', 'a.occurred_at', 'a.request_id', 'a.previous_values', 'a.new_values', 'a.reason', 'a.context']);
        $page = $query->orderByDesc('a.occurred_at')->orderByDesc('a.id')->cursorPaginate((int) $data['per_page'], ['*'], 'cursor');

        return ApiResponse::page($page, ApiResponse::publicIdentifier(...));
    }

    /** @param array<string,mixed> $data */
    private function offset(Builder $query, array $data): JsonResponse
    {
        $page = $query->simplePaginate((int) $data['per_page'], ['*'], 'page', (int) $data['page']);

        return response()->json(['data' => $page->items(), 'meta' => ['request_id' => request()->attributes->get('request_id')], 'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => null, 'has_more' => $page->hasMorePages()]]);
    }
}
