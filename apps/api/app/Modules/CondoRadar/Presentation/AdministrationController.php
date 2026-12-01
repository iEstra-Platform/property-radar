<?php

namespace App\Modules\CondoRadar\Presentation;

use App\Modules\CondoRadar\Infrastructure\RefreshDevelopmentSummary;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AdministrationController
{
    public function __construct(private SecurityAudit $audit) {}

    public function index(Request $request, string $resource): JsonResponse
    {
        [$query,$sorts,$search,$status] = $this->resource($resource);
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])], 'q' => ['nullable', 'string', 'max:120'], 'sort' => ['nullable', Rule::in(array_keys($sorts))], 'direction' => ['nullable', Rule::in(['asc', 'desc'])], 'status' => ['nullable', 'string', 'max:32'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        if (! empty($data['q'])) {
            $query->where($search, 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        if (! empty($data['status'])) {
            abort_unless($status !== null, 422);
            $query->where($status, $data['status']);
        }
        $created = ['sources' => 'condo_sources.created_at', 'developers' => 'condo_developers.created_at', 'developments' => 'd.created_at', 'towers' => 't.created_at', 'unit-types' => 'u.created_at', 'offers' => 'o.created_at', 'promotions' => 'p.created_at', 'payment-schedules' => 'p.created_at', 'construction-updates' => 'u.created_at', 'turnover-schedules' => 't.created_at', 'regulatory-documents' => 'd.created_at', 'verification-records' => 'r.created_at'][$resource];
        if (! empty($data['from'])) {
            $query->where($created, '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->where($created, '<', date('Y-m-d', strtotime($data['to'].' +1 day')));
        }
        $direction = $data['direction'] ?? 'desc';
        $query->orderBy($sorts[$data['sort'] ?? array_key_first($sorts)], $direction)->orderBy('id', $direction);
        $page = $query->simplePaginate((int) ($data['per_page'] ?? 25), ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => ['request_id' => $request->attributes->get('request_id')], 'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => null, 'has_more' => $page->hasMorePages()]]);
    }

    public function lookup(Request $request, string $resource): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'development' => ['nullable', 'ulid'], 'unit_type' => ['nullable', 'ulid']]);
        $query = match ($resource) {
            'developers' => DB::table('condo_developers')->select(['public_id as id', 'name']),
            'developments' => DB::table('condo_developments')->select(['public_id as id', 'name']),
            'towers' => DB::table('condo_towers')->select(['public_id as id', 'name']),
            'unit-types' => DB::table('condo_unit_types')->select(['public_id as id', 'name']),
            'offers' => DB::table('condo_offers')->select(['public_id as id', 'title as name']),
            'sources' => DB::table('condo_sources')->where('active', true)->select(['public_id as id', 'name']),
            'cities' => DB::table('geography_cities')->select(['public_id as id', 'name']),
            default => abort(404),
        };
        if (! empty($data['q'])) {
            $query->where($resource === 'offers' ? 'title' : 'name', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        if (in_array($resource, ['towers', 'unit-types'], true) && ! empty($data['development'])) {
            $query->whereIn('development_id', DB::table('condo_developments')->select('id')->where('public_id', $data['development']));
        }
        if ($resource === 'offers' && ! empty($data['unit_type'])) {
            $query->whereIn('unit_type_id', DB::table('condo_unit_types')->select('id')->where('public_id', $data['unit_type']));
        }

        return ApiResponse::success($query->orderBy('name')->limit(20)->get());
    }

    public function save(Request $request, string $resource, ?string $id = null): JsonResponse
    {
        /** @var User $actor */ $actor = $request->user();
        abort_unless($actor->hasPermission('condo.manage'), 403);
        $schemas = [
            'sources' => ['table' => 'condo_sources', 'fields' => ['name' => ['required', 'string', 'max:180'], 'url' => ['required', 'url:https', 'max:2000'], 'source_type' => ['required', Rule::in(['developer', 'government', 'news', 'other'])], 'reuse_authorization' => ['required', 'string', 'min:10', 'max:2000'], 'active' => ['sometimes', 'boolean']]],
            'developers' => ['table' => 'condo_developers', 'fields' => ['name' => ['required', 'string', 'max:180'], 'slug' => ['required', 'string', 'max:220', 'regex:/^[a-z0-9-]+$/'], 'official_website' => ['nullable', 'url:https', 'max:2000'], 'description' => ['nullable', 'string', 'max:12000'], 'status' => ['sometimes', Rule::in(['active', 'inactive', 'unverified'])]]],
            'developments' => ['table' => 'condo_developments', 'fields' => ['developer' => ['required', 'ulid'], 'city' => ['nullable', 'ulid'], 'status_source' => ['nullable', 'ulid', Rule::requiredIf(fn () => $request->boolean('is_published'))], 'name' => ['required', 'string', 'max:200'], 'slug' => ['required', 'string', 'max:240', 'regex:/^[a-z0-9-]+$/'], 'address' => ['nullable', 'string', 'max:1000'], 'description' => ['nullable', 'string', 'max:12000'], 'status' => ['required', Rule::in(['announced', 'upcoming_launch', 'pre_selling', 'under_construction', 'completed', 'ready_for_occupancy', 'turnover_ongoing', 'operational', 'cancelled', 'unknown'])], 'is_published' => ['sometimes', 'boolean'], 'claimed_tower_count' => ['nullable', 'integer', 'min:0'], 'verified_tower_count' => ['nullable', 'integer', 'min:0'], 'claimed_unit_count' => ['nullable', 'integer', 'min:0'], 'verified_unit_count' => ['nullable', 'integer', 'min:0'], 'announced_at' => ['nullable', 'date'], 'launch_at' => ['nullable', 'date'], 'construction_started_at' => ['nullable', 'date'], 'target_turnover_at' => ['nullable', 'date'], 'actual_turnover_at' => ['nullable', 'date']]],
            'towers' => ['table' => 'condo_towers', 'fields' => ['development' => ['required', 'ulid'], 'name' => ['required', 'string', 'max:140'], 'status' => ['required', Rule::in(['announced', 'upcoming_launch', 'pre_selling', 'under_construction', 'completed', 'ready_for_occupancy', 'turnover_ongoing', 'operational', 'cancelled', 'unknown'])], 'launch_at' => ['nullable', 'date'], 'construction_started_at' => ['nullable', 'date'], 'target_turnover_at' => ['nullable', 'date'], 'actual_turnover_at' => ['nullable', 'date']]],
            'unit-types' => ['table' => 'condo_unit_types', 'fields' => ['development' => ['required', 'ulid'], 'tower' => ['nullable', 'ulid'], 'name' => ['required', 'string', 'max:140'], 'bedrooms' => ['nullable', 'integer', 'min:0', 'max:100'], 'bathrooms' => ['nullable', 'numeric', 'min:0', 'max:100'], 'floor_area_sqm' => ['nullable', 'numeric', 'min:0', 'max:999999'], 'layout_description' => ['nullable', 'string', 'max:5000']]],
            'offers' => ['table' => 'condo_offers', 'fields' => ['unit_type' => ['required', 'ulid'], 'source' => ['required', 'ulid'], 'title' => ['required', 'string', 'max:180'], 'status' => ['required', Rule::in(['available', 'reserved', 'sold', 'withdrawn', 'unknown'])], 'price_minor' => ['nullable', 'integer', 'min:0', 'max:900000000000000'], 'effective_at' => ['nullable', 'date'], 'verified_at' => ['nullable', 'date'], 'source_url' => ['required', 'url:https', 'max:2000']]],
            'payment-schedules' => ['table' => 'condo_payment_schedules', 'fields' => ['offer' => ['required', 'ulid'], 'source' => ['required', 'ulid'], 'total_contract_price_minor' => ['nullable', 'integer', 'min:0', 'max:900000000000000'], 'reservation_fee_minor' => ['nullable', 'integer', 'min:0', 'max:900000000000000'], 'required_equity_minor' => ['nullable', 'integer', 'min:0', 'max:900000000000000'], 'equity_period_months' => ['nullable', 'integer', 'min:0', 'max:600'], 'monthly_equity_minor' => ['nullable', 'integer', 'min:0', 'max:900000000000000'], 'remaining_balance_minor' => ['nullable', 'integer', 'min:0', 'max:900000000000000'], 'financing_method' => ['nullable', 'string', 'max:40'], 'disclosed_fees' => ['sometimes', 'array', 'max:30'], 'promotion_valid_until' => ['nullable', 'date'], 'source_url' => ['required', 'url:https', 'max:2000'], 'effective_at' => ['required', 'date']]],
            'promotions' => ['table' => 'condo_promotions', 'fields' => ['development' => ['required', 'ulid'], 'offer' => ['nullable', 'ulid'], 'source' => ['required', 'ulid'], 'title' => ['required', 'string', 'max:180'], 'details' => ['nullable', 'string', 'max:5000'], 'valid_from' => ['nullable', 'date'], 'valid_until' => ['nullable', 'date'], 'source_url' => ['required', 'url:https', 'max:2000'], 'verified_at' => ['nullable', 'date']]],
            'construction-updates' => ['table' => 'condo_construction_updates', 'fields' => ['development' => ['required', 'ulid'], 'tower' => ['nullable', 'ulid'], 'source' => ['required', 'ulid'], 'update_date' => ['required', 'date'], 'summary' => ['required', 'string', 'max:1000'], 'progress_percent' => ['nullable', 'numeric', 'min:0', 'max:100'], 'verified_at' => ['nullable', 'date']]],
            'turnover-schedules' => ['table' => 'condo_turnover_schedules', 'fields' => ['development' => ['required', 'ulid'], 'tower' => ['nullable', 'ulid'], 'source' => ['nullable', 'ulid'], 'target_date' => ['nullable', 'date'], 'actual_date' => ['nullable', 'date'], 'status' => ['required', Rule::in(['unknown', 'scheduled', 'ongoing', 'completed', 'delayed'])], 'verified_at' => ['nullable', 'date']]],
        ];
        abort_unless(isset($schemas[$resource]), 404);
        $schema = $schemas[$resource];
        if ($resource === 'offers') {
            $schema['fields']['verified_at'] = ['nullable', 'date'];
        }
        if ($resource === 'payment-schedules') {
            $schema['fields']['verified_at'] = ['nullable', 'date'];
        }
        if ($resource === 'promotions') {
            $schema['fields']['verified_at'] = ['nullable', 'date'];
        }
        $rules = $schema['fields'] + ['reason' => ['required', 'string', 'min:5', 'max:500']];
        $data = $request->validate($rules);
        $reason = $data['reason'];
        unset($data['reason']);
        if (($data['verified_at'] ?? null) !== null || (($resource === 'developments') && ($data['is_published'] ?? false))) {
            abort_unless($actor->hasPermission('condo.verify'), 403);
        }
        abort_if($resource === 'payment-schedules' && $id, 422, 'Create a new payment schedule version; previous versions are retained.');
        $relations = ['developer' => 'condo_developers', 'development' => 'condo_developments', 'tower' => 'condo_towers', 'unit_type' => 'condo_unit_types', 'offer' => 'condo_offers', 'source' => 'condo_sources', 'city' => 'geography_cities', 'status_source' => 'condo_sources'];
        $before = [];
        foreach ($data as $key => $value) {
            if (isset($relations[$key])) {
                $table = $relations[$key];
                $data[$key.'_id'] = $value === null ? null : DB::table($table)->where('public_id', $value)->value('id') ?? abort(422, "Unknown {$key}.");
                unset($data[$key]);
            }
        }
        if (isset($data['disclosed_fees']) && is_array($data['disclosed_fees'])) {
            $data['disclosed_fees'] = json_encode($data['disclosed_fees'], JSON_THROW_ON_ERROR);
        }
        if ($resource === 'developments' && ($data['is_published'] ?? false)) {
            $data['last_verified_at'] = now();
        }
        $table = $schema['table'];
        $public = DB::transaction(function () use ($table, $data, $id, $actor, $resource, $reason, &$before) {
            if ($resource === 'sources' && $id) {
                DB::select('SELECT pg_advisory_xact_lock(73121)');
            }
            if ($id) {
                $row = DB::table($table)->where('public_id', $id)->lockForUpdate()->first();
                abort_unless($row !== null, 404);
                $before = (array) $row;
                DB::table($table)->where('id', $row->id)->update($data + ['updated_at' => now()]);
                $public = $id;
            } else {
                $data['created_at'] = now();
                $data['updated_at'] = now();
                $data['public_id'] = strtolower((string) Str::ulid());
                $data['id'] = DB::table($table)->insertGetId($data);
                $public = DB::table($table)->where('id', $data['id'])->value('public_id');
            }
            $after = DB::table($table)->where('public_id', $public)->first();
            if ($resource === 'sources' && $id) {
                // A precomputed summary can contain claims from this source. Remove it
                // in the same transaction so a revocation cannot leave stale public values.
                $sourceId = $after->id;
                $offerDevelopments = DB::table('condo_offers as offer')->join('condo_unit_types as unit', 'unit.id', '=', 'offer.unit_type_id')->where('offer.source_id', $sourceId)->select('unit.development_id');
                $paymentDevelopments = DB::table('condo_payment_schedules as payment')->join('condo_offers as offer', 'offer.id', '=', 'payment.offer_id')->join('condo_unit_types as unit', 'unit.id', '=', 'offer.unit_type_id')->where('payment.source_id', $sourceId)->select('unit.development_id');
                $updateDevelopments = DB::table('condo_construction_updates')->where('source_id', $sourceId)->select('development_id');
                $turnoverDevelopments = DB::table('condo_turnover_schedules')->where('source_id', $sourceId)->select('development_id');
                DB::table('condo_development_summaries')->where(function ($query) use ($offerDevelopments, $paymentDevelopments, $updateDevelopments, $turnoverDevelopments) {
                    $query->whereIn('development_id', $offerDevelopments)->orWhereIn('development_id', $paymentDevelopments)->orWhereIn('development_id', $updateDevelopments)->orWhereIn('development_id', $turnoverDevelopments);
                })->delete();
            }
            if ($resource === 'payment-schedules') {
                DB::table('condo_payment_schedules')->where('offer_id', $after->offer_id)->where('id', '<>', $after->id)->whereNull('superseded_at')->update(['superseded_at' => now(), 'updated_at' => now()]);
            }
            if ($resource === 'offers' && $after->price_minor !== ($before['price_minor'] ?? null)) {
                DB::table('condo_offer_price_history')->insert(['offer_id' => $after->id, 'price_minor' => $after->price_minor, 'currency' => $after->currency, 'source_id' => $after->source_id, 'effective_at' => $after->effective_at ?? now()->toDateString(), 'recorded_at' => now()]);
            }
            if (in_array($resource, ['developments', 'towers'], true) && (($before['status'] ?? null) !== $after->status)) {
                $developmentId = $resource === 'developments' ? $after->id : $after->development_id;
                DB::table('condo_development_status_history')->insert(['development_id' => $developmentId, 'tower_id' => $resource === 'towers' ? $after->id : null, 'previous_status' => $before['status'] ?? null, 'status' => $after->status, 'source_id' => $after->status_source_id ?? null, 'reason' => $reason, 'actor_id' => $actor->id, 'recorded_at' => now()]);
            }
            $this->audit->record($actor, 'condoradar.'.($id ? 'updated' : 'created'), $resource, $public, $before, (array) $after, $reason);

            return $public;
        });
        $developmentId = match ($resource) {
            'developments' => DB::table('condo_developments')->where('public_id', $public)->value('id'),
            'towers' => DB::table('condo_towers')->where('public_id', $public)->value('development_id'),
            'unit-types' => DB::table('condo_unit_types')->where('public_id', $public)->value('development_id'),
            'offers' => DB::table('condo_offers as o')->join('condo_unit_types as u', 'u.id', '=', 'o.unit_type_id')->where('o.public_id', $public)->value('u.development_id'),
            'payment-schedules' => DB::table('condo_payment_schedules as p')->join('condo_offers as o', 'o.id', '=', 'p.offer_id')->join('condo_unit_types as u', 'u.id', '=', 'o.unit_type_id')->where('p.public_id', $public)->value('u.development_id'),
            'promotions','construction-updates','turnover-schedules' => DB::table($table)->where('public_id', $public)->value('development_id'),
            default => null,
        };
        if ($developmentId) {
            RefreshDevelopmentSummary::dispatch((int) $developmentId)->afterCommit();
        }

        return ApiResponse::success(['id' => $public, 'message' => 'Saved.'], $id ? 200 : 201);
    }

    /** @return array{0:Builder,1:array<string,string>,2:string,3:?string} */
    private function resource(string $resource): array
    {
        return match ($resource) {
            'sources' => [DB::table('condo_sources')->select(['public_id as id', 'name', 'url', 'source_type', 'reuse_authorization', 'active', 'created_at']), ['name' => 'name', 'source_type' => 'source_type', 'active' => 'active', 'created_at' => 'created_at'], 'name', null],
            'developers' => [DB::table('condo_developers')->select(['public_id as id', 'name', 'slug', 'official_website', 'status', 'created_at']), ['name' => 'name', 'status' => 'status', 'created_at' => 'created_at'], 'name', 'status'],
            'developments' => [DB::table('condo_developments as d')->join('condo_developers as dev', 'dev.id', '=', 'd.developer_id')->select(['d.public_id as id', 'd.name', 'dev.name as developer', 'd.status', 'd.is_published', 'd.target_turnover_at', 'd.last_verified_at', 'd.created_at']), ['name' => 'd.name', 'status' => 'd.status', 'target_turnover_at' => 'd.target_turnover_at', 'created_at' => 'd.created_at'], 'd.name', 'd.status'],
            'towers' => [DB::table('condo_towers as t')->join('condo_developments as d', 'd.id', '=', 't.development_id')->select(['t.public_id as id', 't.name', 'd.name as development', 't.status', 't.target_turnover_at', 't.created_at']), ['name' => 't.name', 'status' => 't.status', 'target_turnover_at' => 't.target_turnover_at', 'created_at' => 't.created_at'], 't.name', 't.status'],
            'unit-types' => [DB::table('condo_unit_types as u')->join('condo_developments as d', 'd.id', '=', 'u.development_id')->select(['u.public_id as id', 'u.name', 'd.name as development', 'u.bedrooms', 'u.bathrooms', 'u.floor_area_sqm', 'u.created_at']), ['name' => 'u.name', 'bedrooms' => 'u.bedrooms', 'floor_area_sqm' => 'u.floor_area_sqm', 'created_at' => 'u.created_at'], 'u.name', null],
            'offers' => [DB::table('condo_offers as o')->join('condo_unit_types as u', 'u.id', '=', 'o.unit_type_id')->join('condo_sources as s', 's.id', '=', 'o.source_id')->select(['o.public_id as id', 'o.title', 'u.name as unit_type', 'o.status', 'o.price_minor', 's.name as source', 'o.verified_at', 'o.created_at']), ['title' => 'o.title', 'status' => 'o.status', 'price_minor' => 'o.price_minor', 'created_at' => 'o.created_at'], 'o.title', 'o.status'],
            'promotions' => [DB::table('condo_promotions as p')->join('condo_developments as d', 'd.id', '=', 'p.development_id')->select(['p.public_id as id', 'p.title', 'd.name as development', 'p.valid_from', 'p.valid_until', 'p.verified_at', 'p.created_at']), ['title' => 'p.title', 'valid_from' => 'p.valid_from', 'valid_until' => 'p.valid_until', 'created_at' => 'p.created_at'], 'p.title', null],
            'payment-schedules' => [DB::table('condo_payment_schedules as p')->join('condo_offers as o', 'o.id', '=', 'p.offer_id')->select(['p.public_id as id', 'o.title as offer', 'p.total_contract_price_minor', 'p.monthly_equity_minor', 'p.equity_period_months', 'p.effective_at', 'p.created_at']), ['total_contract_price_minor' => 'p.total_contract_price_minor', 'monthly_equity_minor' => 'p.monthly_equity_minor', 'effective_at' => 'p.effective_at', 'created_at' => 'p.created_at'], 'o.title', null],
            'construction-updates' => [DB::table('condo_construction_updates as u')->join('condo_developments as d', 'd.id', '=', 'u.development_id')->select(['u.public_id as id', 'd.name as development', 'u.update_date', 'u.summary', 'u.progress_percent', 'u.verified_at', 'u.created_at']), ['update_date' => 'u.update_date', 'progress_percent' => 'u.progress_percent', 'created_at' => 'u.created_at'], 'd.name', null],
            'turnover-schedules' => [DB::table('condo_turnover_schedules as t')->join('condo_developments as d', 'd.id', '=', 't.development_id')->select(['t.public_id as id', 'd.name as development', 't.target_date', 't.actual_date', 't.status', 't.verified_at', 't.created_at']), ['target_date' => 't.target_date', 'actual_date' => 't.actual_date', 'status' => 't.status', 'created_at' => 't.created_at'], 'd.name', 't.status'],
            'regulatory-documents' => [DB::table('condo_project_documents as d')->join('condo_developments as dev', 'dev.id', '=', 'd.development_id')->whereIn('d.document_type', ['license_to_sell', 'permit'])->select(['d.public_id as id', 'd.title', 'dev.name as development', 'd.document_type', 'd.claim_type', 'd.verified_at', 'd.created_at']), ['title' => 'd.title', 'document_type' => 'd.document_type', 'claim_type' => 'd.claim_type', 'created_at' => 'd.created_at'], 'd.title', null],
            'verification-records' => [DB::table('condo_source_references as r')->leftJoin('condo_developments as d', 'd.id', '=', 'r.development_id')->select(['r.public_id as id', 'r.resource_type', 'r.resource_id', 'd.name as development', 'r.claim_type', 'r.verified_at', 'r.created_at']), ['resource_type' => 'r.resource_type', 'claim_type' => 'r.claim_type', 'created_at' => 'r.created_at'], 'r.resource_type', null],
            default => abort(404),
        };
    }
}
