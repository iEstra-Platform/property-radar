<?php

namespace App\Modules\CondoRadar\Application;

use App\Modules\Catalog\Application\CebuMarket;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class Discovery
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['upcoming', 'announced', 'upcoming_launch', 'pre_selling', 'under_construction', 'completed', 'ready_for_occupancy', 'turnover_ongoing', 'operational', 'cancelled', 'unknown'])],
            'developer' => ['nullable', 'ulid'], 'city' => ['nullable', 'ulid'], 'unit_type' => ['nullable', 'ulid'], 'market' => ['nullable', Rule::in(['cebu'])],
            'min_price' => ['nullable', 'integer', 'min:0', 'max:900000000000000'], 'max_price' => ['nullable', 'integer', 'min:0', 'max:900000000000000', 'gte:min_price'],
            'max_monthly_equity' => ['nullable', 'integer', 'min:0', 'max:900000000000000'], 'turnover_from' => ['nullable', 'date_format:Y-m-d'], 'turnover_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:turnover_from'],
            'sort' => ['nullable', Rule::in(['newest', 'price_low', 'price_high', 'turnover'])], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'], 'cursor' => ['nullable', 'string', 'max:2048'],
        ]);
        $q = $this->publicQuery();
        if (($filters['market'] ?? null) === 'cebu') {
            CebuMarket::constrain($q, 'city.id');
        }
        if (! empty($filters['q'])) {
            $q->where('d.name', 'ilike', '%'.addcslashes($filters['q'], '%_\\').'%');
        }
        if (($filters['status'] ?? null) === 'upcoming') {
            $q->whereIn('d.status', ['announced', 'upcoming_launch']);
        } elseif (! empty($filters['status'])) {
            $q->where('d.status', $filters['status']);
        }
        if (! empty($filters['developer'])) {
            $q->where('dev.public_id', $filters['developer']);
        }
        if (! empty($filters['city'])) {
            $q->where('city.public_id', $filters['city']);
        }
        if (isset($filters['min_price'])) {
            $q->where('s.max_verified_price_minor', '>=', $filters['min_price']);
        }
        if (isset($filters['max_price'])) {
            $q->where('s.min_verified_price_minor', '<=', $filters['max_price']);
        }
        if (! empty($filters['unit_type'])) {
            $q->whereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('condo_unit_types as ut')->whereColumn('ut.development_id', 'd.id')->where('ut.public_id', $filters['unit_type']));
        }
        if (isset($filters['max_monthly_equity'])) {
            $q->whereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('condo_payment_schedules as ps')->join('condo_offers as o', 'o.id', '=', 'ps.offer_id')->join('condo_unit_types as ut', 'ut.id', '=', 'o.unit_type_id')->join('condo_sources as offer_source', 'offer_source.id', '=', 'o.source_id')->join('condo_sources as payment_source', 'payment_source.id', '=', 'ps.source_id')->where('offer_source.active', true)->where('payment_source.active', true)->whereRaw('length(trim(offer_source.reuse_authorization)) > 0')->whereRaw('length(trim(payment_source.reuse_authorization)) > 0')->whereColumn('ut.development_id', 'd.id')->where('o.status', 'available')->whereNotNull('o.verified_at')->whereNotNull('ps.verified_at')->where('ps.monthly_equity_minor', '<=', $filters['max_monthly_equity'])->whereNull('ps.superseded_at'));
        }
        if (! empty($filters['turnover_from']) || ! empty($filters['turnover_to'])) {
            $q->whereExists(function (Builder $sub) use ($filters) {
                $sub->selectRaw('1')->from('condo_turnover_schedules as ts')->join('condo_sources as turnover_source', 'turnover_source.id', '=', 'ts.source_id')->where('turnover_source.active', true)->whereRaw('length(trim(turnover_source.reuse_authorization)) > 0')->whereColumn('ts.development_id', 'd.id')->whereNotNull('ts.verified_at');
                if (! empty($filters['turnover_from'])) {
                    $sub->where('ts.target_date', '>=', $filters['turnover_from']);
                } if (! empty($filters['turnover_to'])) {
                    $sub->where('ts.target_date', '<=', $filters['turnover_to']);
                }
            });
        }
        match ($filters['sort'] ?? 'newest') {
            'price_low' => $q->selectRaw('COALESCE(s.min_verified_price_minor,9223372036854775807) AS cursor_price_low')->orderBy('cursor_price_low')->orderBy('d.id'),
            'price_high' => $q->selectRaw('COALESCE(s.max_verified_price_minor,-1) AS cursor_price_high')->orderByDesc('cursor_price_high')->orderByDesc('d.id'),
            'turnover' => $q->selectRaw("COALESCE(d.target_turnover_at,DATE '9999-12-31') AS cursor_turnover_sort")->orderBy('cursor_turnover_sort')->orderBy('d.id'),
            default => $q->orderByDesc('d.id'),
        };
        $columns = ['d.public_id', 'd.name', 'd.slug', 'd.status', 'd.address', 'd.description', 'd.claimed_tower_count', 'd.verified_tower_count', 'd.claimed_unit_count', 'd.verified_unit_count', 'd.announced_at', 'd.launch_at', 'd.construction_started_at', 'd.target_turnover_at', 'd.actual_turnover_at', 'd.last_verified_at', 'dev.name as developer', 'dev.slug as developer_slug', 'dev.official_website', 'city.name as city', 'status_source.name as status_source', 's.min_verified_price_minor', 's.max_verified_price_minor', 's.min_verified_monthly_equity_minor', 's.available_unit_type_count', 's.latest_verified_construction_at', 's.turnover_summary', 'd.id'];
        $columns[] = DB::raw('(SELECT m.public_id FROM condo_project_media m WHERE m.development_id=d.id AND m.status=\'ready\' AND length(trim(m.reuse_authorization)) > 0 ORDER BY m.sort_order,m.id LIMIT 1) AS thumbnail_id');
        $columns[] = DB::raw('(SELECT m.alt FROM condo_project_media m WHERE m.development_id=d.id AND m.status=\'ready\' AND length(trim(m.reuse_authorization)) > 0 ORDER BY m.sort_order,m.id LIMIT 1) AS thumbnail_alt');
        $columns[] = DB::raw('(SELECT m.reuse_authorization FROM condo_project_media m WHERE m.development_id=d.id AND m.status=\'ready\' AND length(trim(m.reuse_authorization)) > 0 ORDER BY m.sort_order,m.id LIMIT 1) AS thumbnail_provenance');
        if (($filters['sort'] ?? 'newest') === 'price_low') {
            $columns[] = DB::raw('COALESCE(s.min_verified_price_minor,9223372036854775807) AS cursor_price_low');
        }
        if (($filters['sort'] ?? 'newest') === 'price_high') {
            $columns[] = DB::raw('COALESCE(s.max_verified_price_minor,-1) AS cursor_price_high');
        }
        if (($filters['sort'] ?? 'newest') === 'turnover') {
            $columns[] = DB::raw("COALESCE(d.target_turnover_at,DATE '9999-12-31') AS cursor_turnover_sort");
        }
        $page = $q->cursorPaginate((int) ($filters['per_page'] ?? 24), $columns);

        return ApiResponse::page($page, function ($row) {
            $row->id = $row->public_id;
            $row->thumbnail_id = $row->thumbnail_id ? '/api/v1/condos/media/'.$row->thumbnail_id : null;
            unset($row->public_id,$row->cursor_price_low,$row->cursor_price_high,$row->cursor_turnover_sort);

            return $row;
        });
    }

    public function show(string $slug): JsonResponse
    {
        $row = $this->publicQuery()->where('d.slug', $slug)->firstOrFail();
        $row->thumbnail_id = $row->thumbnail_id ? '/api/v1/condos/media/'.$row->thumbnail_id : null;
        $row->id = $row->public_id;
        unset($row->public_id);

        return ApiResponse::success($row);
    }

    public function section(string $slug, string $section): JsonResponse
    {
        $dev = DB::table('condo_developments as d')->where('d.slug', $slug)->whereIn('d.id', PublicDevelopments::ids())->firstOrFail(['d.id']);
        $rows = match ($section) {
            'amenities' => DB::table('condo_development_amenities as da')->join('condo_amenities as a', 'a.id', '=', 'da.amenity_id')->where('da.development_id', $dev->id)->orderBy('a.name')->limit(100)->get(['a.public_id as id', 'a.name', 'da.claim_type', 'da.source_url', 'da.verified_at']),
            'towers' => DB::table('condo_towers')->where('development_id', $dev->id)->select(['public_id as id', 'name', 'status', 'target_turnover_at', 'actual_turnover_at'])->orderBy('id')->limit(50)->get(),
            'unit-types' => DB::table('condo_unit_types as ut')->leftJoin('condo_towers as t', 't.id', '=', 'ut.tower_id')->where('ut.development_id', $dev->id)->select(['ut.public_id as id', 'ut.name', 'ut.bedrooms', 'ut.bathrooms', 'ut.floor_area_sqm', 't.name as tower'])->orderBy('ut.id')->limit(50)->get(),
            'offers' => DB::table('condo_offers as o')->join('condo_unit_types as ut', 'ut.id', '=', 'o.unit_type_id')->join('condo_sources as src', 'src.id', '=', 'o.source_id')->where('ut.development_id', $dev->id)->where('src.active', true)->whereRaw('length(trim(src.reuse_authorization)) > 0')->where('o.status', 'available')->whereNotNull('o.verified_at')->select(['o.public_id as id', 'o.title', 'o.price_minor', 'o.currency', 'o.effective_at', 'o.source_url', 'ut.name as unit_type', 'src.name as source'])->orderBy('o.price_minor')->limit(50)->get(),
            'payments' => DB::table('condo_payment_schedules as ps')->join('condo_offers as o', 'o.id', '=', 'ps.offer_id')->join('condo_sources as src', 'src.id', '=', 'ps.source_id')->join('condo_sources as offer_src', 'offer_src.id', '=', 'o.source_id')->join('condo_unit_types as ut', 'ut.id', '=', 'o.unit_type_id')->where('ut.development_id', $dev->id)->where('src.active', true)->where('offer_src.active', true)->whereRaw('length(trim(src.reuse_authorization)) > 0')->whereRaw('length(trim(offer_src.reuse_authorization)) > 0')->where('o.status', 'available')->whereNotNull('o.verified_at')->whereNotNull('ps.verified_at')->whereNull('ps.superseded_at')->orderByDesc('ps.effective_at')->limit(20)->get(['ps.public_id as id', 'ut.name as unit_type', 'ps.total_contract_price_minor', 'ps.reservation_fee_minor', 'ps.required_equity_minor', 'ps.equity_period_months', 'ps.monthly_equity_minor', 'ps.remaining_balance_minor', 'ps.financing_method', 'ps.disclosed_fees', 'ps.promotion_valid_until', 'ps.source_url', 'ps.effective_at']),
            'timeline' => DB::table('condo_construction_updates as u')->join('condo_sources as src', 'src.id', '=', 'u.source_id')->where('u.development_id', $dev->id)->where('src.active', true)->whereRaw('length(trim(src.reuse_authorization)) > 0')->orderByDesc('u.update_date')->limit(20)->get(['u.public_id as id', 'u.tower_id', 'u.update_date', 'u.summary', 'u.progress_percent', 'u.verified_at', 'src.name as source']),
            'documents' => DB::table('condo_project_documents as docs')->join('condo_sources as src', 'src.id', '=', 'docs.source_id')->where('docs.development_id', $dev->id)->whereNotNull('docs.verified_at')->where('src.active', true)->whereRaw('length(trim(src.reuse_authorization)) > 0')->orderByDesc('docs.published_at')->limit(30)->get(['docs.public_id as id', 'docs.title', 'docs.document_type', 'docs.document_url', 'docs.published_at', 'docs.verified_at', 'docs.claim_type']),
            'promotions' => DB::table('condo_promotions as promotion')->join('condo_sources as src', 'src.id', '=', 'promotion.source_id')->where('promotion.development_id', $dev->id)->where('src.active', true)->whereRaw('length(trim(src.reuse_authorization)) > 0')->orderByDesc('promotion.valid_from')->limit(20)->get(['promotion.public_id as id', 'promotion.title', 'promotion.details', 'promotion.valid_from', 'promotion.valid_until', 'promotion.source_url', 'promotion.verified_at']),
            default => abort(404),
        };

        return ApiResponse::success($rows);
    }

    public function developers(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'], 'cursor' => ['nullable', 'string', 'max:2048']]);
        $q = DB::table('condo_developers as dev')->where('dev.status', 'active')->whereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('condo_developments as d')->whereColumn('d.developer_id', 'dev.id')->whereIn('d.id', PublicDevelopments::ids()));
        if (! empty($data['q'])) {
            $q->where('dev.name', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        $page = $q->orderBy('dev.name')->orderBy('dev.id')->cursorPaginate((int) ($data['per_page'] ?? 24), ['dev.public_id as id', 'dev.name', 'dev.slug', 'dev.official_website', 'dev.description', 'dev.id as cursor_id']);

        return ApiResponse::page($page, fn ($row) => (function ($row) {
            unset($row->cursor_id);

            return $row;
        })($row));
    }

    public function developer(string $slug): JsonResponse
    {
        $developer = DB::table('condo_developers as dev')->where('dev.slug', $slug)->where('dev.status', 'active')->whereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('condo_developments as visible')->whereColumn('visible.developer_id', 'dev.id')->whereIn('visible.id', PublicDevelopments::ids()))->firstOrFail();
        $developments = DB::table('condo_developments as d')->leftJoin('geography_cities as c', 'c.id', '=', 'd.city_id')->leftJoin('condo_development_summaries as s', 's.development_id', '=', 'd.id')->where('d.developer_id', $developer->id)->whereIn('d.id', PublicDevelopments::ids())->orderByDesc('d.id')->limit(50)->get(['d.public_id as id', 'd.name', 'd.slug', 'd.status', 'c.name as city', 's.min_verified_price_minor', 's.max_verified_price_minor', 'd.target_turnover_at']);
        unset($developer->id,$developer->created_at,$developer->updated_at,$developer->status);

        return ApiResponse::success(['developer' => $developer, 'developments' => $developments]);
    }

    public function compare(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:2', 'max:4'], 'ids.*' => ['required', 'ulid']])['ids'];
        abort_if(count(array_unique($ids)) !== count($ids), 422, 'Choose each development once.');
        $rows = $this->publicQuery()->whereIn('d.public_id', $ids)->get();
        abort_if($rows->count() !== count($ids), 404, 'One or more developments are unavailable.');

        return ApiResponse::success($rows->map(function ($row) {
            $row->id = $row->public_id;
            unset($row->public_id);

            return $row;
        }));
    }

    public function lookup(Request $request, string $resource): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'development' => ['nullable', 'ulid']]);
        $q = match ($resource) {
            'developers' => DB::table('condo_developers as dev')->where('dev.status', 'active')->whereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('condo_developments as visible')->whereColumn('visible.developer_id', 'dev.id')->whereIn('visible.id', PublicDevelopments::ids()))->select(['dev.public_id as id', 'dev.name']),
            'cities' => DB::table('geography_cities')->select(['public_id as id', 'name']),
            'unit-types' => DB::table('condo_unit_types as u')->join('condo_developments as d', 'd.id', '=', 'u.development_id')->whereIn('d.id', PublicDevelopments::ids())->select(['u.public_id as id', 'u.name', 'd.name as development']),
            default => abort(404),
        };
        if (! empty($data['q'])) {
            $q->where($resource === 'unit-types' ? 'u.name' : 'name', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        if ($resource === 'unit-types' && ! empty($data['development'])) {
            $q->where('d.public_id', $data['development']);
        }

        return ApiResponse::success($q->orderBy($resource === 'unit-types' ? 'u.name' : 'name')->limit(20)->get());
    }

    public function saved(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:50'], 'cursor' => ['nullable', 'string', 'max:2048']]);
        $q = DB::table('saved_development_references as saved')->join('condo_developments as d', 'd.id', '=', 'saved.development_id')->join('condo_developers as dev', 'dev.id', '=', 'd.developer_id')->leftJoin('geography_cities as city', 'city.id', '=', 'd.city_id')->leftJoin('condo_development_summaries as s', 's.development_id', '=', 'd.id')->where('saved.user_id', $request->user()->id)->whereIn('d.id', PublicDevelopments::ids());
        $page = $q->orderByDesc('saved.created_at')->orderByDesc('saved.development_id')->cursorPaginate((int) ($data['per_page'] ?? 24), ['d.public_id as id', 'd.name', 'd.slug', 'd.status', 'dev.name as developer', 'city.name as city', 's.min_verified_price_minor', 's.max_verified_price_minor', 'saved.created_at', 'saved.development_id as cursor_id']);

        return ApiResponse::page($page, fn ($row) => (function ($row) {
            unset($row->cursor_id);

            return $row;
        })($row));
    }

    public function save(Request $request, string $id): JsonResponse
    {
        $development = DB::table('condo_developments')->where('public_id', $id)->whereIn('id', PublicDevelopments::ids())->firstOrFail();
        DB::table('saved_development_references')->insertOrIgnore(['user_id' => $request->user()->id, 'development_id' => $development->id, 'created_at' => now()]);

        return ApiResponse::success(['saved' => true], 201);
    }

    public function unsave(Request $request, string $id): JsonResponse
    {
        DB::table('saved_development_references')->where('user_id', $request->user()->id)->whereIn('development_id', DB::table('condo_developments')->select('id')->where('public_id', $id))->delete();

        return ApiResponse::success(['saved' => false]);
    }

    private function publicQuery(): Builder
    {
        return DB::table('condo_developments as d')->join('condo_developers as dev', 'dev.id', '=', 'd.developer_id')->leftJoin('condo_sources as status_source', 'status_source.id', '=', 'd.status_source_id')->leftJoin('geography_cities as city', 'city.id', '=', 'd.city_id')->leftJoin('condo_development_summaries as s', 's.development_id', '=', 'd.id')->whereIn('d.id', PublicDevelopments::ids())->select(['d.id', 'd.public_id', 'd.name', 'd.slug', 'd.status', 'd.address', 'd.description', 'd.claimed_tower_count', 'd.verified_tower_count', 'd.claimed_unit_count', 'd.verified_unit_count', 'd.announced_at', 'd.launch_at', 'd.construction_started_at', 'd.target_turnover_at', 'd.actual_turnover_at', 'd.last_verified_at', 'dev.name as developer', 'dev.slug as developer_slug', 'dev.official_website', 'city.name as city', 'status_source.name as status_source', 'status_source.url as status_source_url', 's.min_verified_price_minor', 's.max_verified_price_minor', 's.min_verified_monthly_equity_minor', 's.available_unit_type_count', 's.latest_verified_construction_at', 's.turnover_summary'])
            ->selectSub(DB::table('condo_project_media as m')->whereColumn('m.development_id', 'd.id')->where('m.status', 'ready')->whereRaw('length(trim(m.reuse_authorization)) > 0')->orderBy('m.sort_order')->orderBy('m.id')->limit(1)->select('m.public_id'), 'thumbnail_id')
            ->selectSub(DB::table('condo_project_media as m')->whereColumn('m.development_id', 'd.id')->where('m.status', 'ready')->whereRaw('length(trim(m.reuse_authorization)) > 0')->orderBy('m.sort_order')->orderBy('m.id')->limit(1)->select('m.alt'), 'thumbnail_alt')
            ->selectSub(DB::table('condo_project_media as m')->whereColumn('m.development_id', 'd.id')->where('m.status', 'ready')->whereRaw('length(trim(m.reuse_authorization)) > 0')->orderBy('m.sort_order')->orderBy('m.id')->limit(1)->select('m.reuse_authorization'), 'thumbnail_provenance');
    }
}
