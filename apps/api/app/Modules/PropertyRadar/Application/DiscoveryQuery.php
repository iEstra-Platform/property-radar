<?php

namespace App\Modules\PropertyRadar\Application;

use App\Modules\Catalog\Application\CebuMarket;
use App\Support\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class DiscoveryQuery
{
    /** @return array<string,mixed> */
    public function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'market' => ['nullable', Rule::in(['cebu'])], 'transaction' => ['nullable', Rule::in(['sale', 'rent', 'auction'])],
            'category' => ['nullable', Rule::in(['residential', 'land', 'commercial'])], 'type' => ['nullable', 'ulid'], 'location' => ['nullable', 'ulid'], 'source' => ['nullable', 'ulid'],
            'foreclosed' => ['nullable', 'boolean'], 'bank_acquired' => ['nullable', 'boolean'], 'government_acquired' => ['nullable', 'boolean'], 'resale' => ['nullable', 'boolean'],
            'min_price' => ['nullable', 'integer', 'min:0', 'max:900000000000000'], 'max_price' => ['nullable', 'integer', 'min:0', 'max:900000000000000', ...($request->filled('min_price') ? ['gte:min_price'] : [])],
            'min_lot' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'max_lot' => ['nullable', 'numeric', 'min:0', 'max:999999999999', ...($request->filled('min_lot') ? ['gte:min_lot'] : [])],
            'min_floor' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'max_floor' => ['nullable', 'numeric', 'min:0', 'max:999999999999', ...($request->filled('min_floor') ? ['gte:min_floor'] : [])],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:100'],
            'auction_from' => ['nullable', 'date_format:Y-m-d'], 'auction_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('auction_from') ? ['after_or_equal:auction_from'] : [])],
            'sort' => ['nullable', Rule::in(['newest', 'price_low', 'price_high'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.config('catalog.public_max_page_size')], 'cursor' => ['nullable', 'string', 'max:2048'],
        ]) + ['per_page' => config('catalog.public_page_size'), 'sort' => 'newest'];
    }

    public function published(): Builder
    {
        return DB::table('property_listings as l')->join('properties as p', 'p.id', '=', 'l.property_id')->join('property_types as t', 't.id', '=', 'p.property_type_id')
            ->join('property_sources as s', 's.id', '=', 'l.source_id')->join('property_locations as loc', 'loc.property_id', '=', 'p.id')
            ->join('geography_cities as c', 'c.id', '=', 'loc.city_id')->leftJoin('geography_barangays as b', 'b.id', '=', 'loc.barangay_id')
            ->where('l.status', 'published')->whereNull('p.archived_at')->where('t.active', true)->where('s.active', true)->whereRaw('length(trim(s.reuse_authorization)) > 0')
            ->whereNotNull('l.last_checked_at')->whereColumn('l.verified_property_revision', 'p.revision')
            ->where(fn (Builder $organization) => $organization->whereNull('l.organization_id')->orWhereExists(fn (Builder $active) => $active->selectRaw('1')->from('organizations as owner_org')->whereColumn('owner_org.id', 'l.organization_id')->where('owner_org.status', 'active')))
            ->where(fn (Builder $q) => $q->whereNull('l.expires_at')->orWhere('l.expires_at', '>', now()))
            ->where(fn (Builder $q) => $q->where('l.transaction_type', '<>', 'auction')->orWhereExists(fn (Builder $a) => $a->selectRaw('1')->from('auctions as a')->join('auction_schedules as sch', 'sch.auction_id', '=', 'a.id')->whereColumn('a.listing_id', 'l.id')->where('sch.status', 'scheduled')->where('sch.deadline_at', '>', now())));
    }

    /** @param array<string,mixed> $filters */
    public function filtered(array $filters): Builder
    {
        $q = $this->published();
        if (($filters['market'] ?? null) === 'cebu') {
            CebuMarket::constrain($q, 'c.id');
        }
        if (! empty($filters['q'])) {
            $q->where('l.title', 'ilike', '%'.addcslashes($filters['q'], '%_\\').'%');
        }
        foreach (['transaction' => 'l.transaction_type', 'category' => 't.category', 'type' => 't.public_id', 'source' => 's.public_id', 'bedrooms' => 'p.bedrooms'] as $key => $column) {
            if (isset($filters[$key])) {
                $q->where($column, $filters[$key]);
            }
        }
        foreach (['foreclosed', 'bank_acquired', 'government_acquired', 'resale'] as $key) {
            if (isset($filters[$key])) {
                $q->where('l.'.$key, (bool) $filters[$key]);
            }
        }
        foreach (['min_price' => ['l.price_sort', '>='], 'max_price' => ['l.price_sort', '<='], 'min_lot' => ['p.lot_area', '>='], 'max_lot' => ['p.lot_area', '<='], 'min_floor' => ['p.floor_area', '>='], 'max_floor' => ['p.floor_area', '<=']] as $key => $condition) {
            if (isset($filters[$key])) {
                if (str_ends_with($key, '_price')) {
                    // Null prices sort last and are never an asking-price match.
                    $q->whereNotNull('l.asking_price_minor');
                }
                $q->where($condition[0], $condition[1], $filters[$key]);
            }
        }
        if (! empty($filters['location'])) {
            $place = DB::table('geographic_places')->where('public_id', $filters['location'])->firstOrFail();
            $table = match ($place->level) {
                'region' => 'geography_regions','province' => 'geography_provinces','city' => 'geography_cities','barangay' => 'geography_barangays',default => abort(422)
            };
            $column = match ($place->level) {
                'region' => 'region_id','province' => 'province_id','city' => 'city_id',default => 'barangay_id'
            };
            $q->where('loc.'.$column, DB::table($table)->where('public_id', $place->public_id)->value('id'));
        }
        if (! empty($filters['auction_from']) || ! empty($filters['auction_to'])) {
            $q->whereExists(function (Builder $a) use ($filters) {
                $a->selectRaw('1')->from('auctions as a')->join('auction_schedules as sch', 'sch.auction_id', '=', 'a.id')->whereColumn('a.listing_id', 'l.id')->where('sch.status', 'scheduled');
                if (! empty($filters['auction_from'])) {
                    $a->where('sch.deadline_at', '>=', CarbonImmutable::parse($filters['auction_from'], 'Asia/Manila')->utc());
                }
                if (! empty($filters['auction_to'])) {
                    $a->where('sch.deadline_at', '<', CarbonImmutable::parse($filters['auction_to'], 'Asia/Manila')->addDay()->utc());
                }
            });
        }

        return $q;
    }

    public function lightweight(Builder $q): Builder
    {
        return $q->select(['l.id', 'l.public_id', 'p.public_id as property_id', 'p.slug', 'l.title', 'l.asking_price_minor', 'l.currency', 'l.transaction_type', 'l.rental_period', 'l.status', 'l.last_checked_at', 'l.published_at', 'l.price_sort', 'l.price_sort_high', 't.name as property_type', 'p.lot_area', 'p.floor_area', 'p.bedrooms', 'c.name as city', 'b.name as barangay', 's.name as source'])
            ->selectSub(DB::table('property_media as m')->whereColumn('m.property_id', 'p.id')->where('m.status', 'ready')->whereRaw('length(trim(m.reuse_authorization)) > 0')->orderBy('m.sort_order')->orderBy('m.id')->limit(1)->select('m.public_id'), 'thumbnail_id')
            ->selectSub(DB::table('property_media as m')->whereColumn('m.property_id', 'p.id')->where('m.status', 'ready')->whereRaw('length(trim(m.reuse_authorization)) > 0')->orderBy('m.sort_order')->orderBy('m.id')->limit(1)->select('m.alt'), 'thumbnail_alt');
    }

    public function feed(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $q = $this->lightweight($this->filtered($filters));
        match ($filters['sort']) {
            'price_low' => $q->orderBy('l.price_sort')->orderBy('l.id'),'price_high' => $q->orderBy('l.price_sort_high')->orderBy('l.id'),default => $q->orderByDesc('l.published_at')->orderByDesc('l.id')
        };

        return ApiResponse::page($q->cursorPaginate((int) $filters['per_page']), function ($row) {
            $row = ApiResponse::publicIdentifier($row);
            unset($row->price_sort,$row->price_sort_high);
            $row->thumbnail_url = $row->thumbnail_id ? '/api/v1/properties/media/'.$row->thumbnail_id.'/thumb' : null;
            unset($row->thumbnail_id);

            return $row;
        });
    }

    public function map(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $bounds = $request->validate(['west' => ['required', 'numeric', 'between:-180,180'], 'east' => ['required', 'numeric', 'between:-180,180', 'gt:west'], 'south' => ['required', 'numeric', 'between:-90,90'], 'north' => ['required', 'numeric', 'between:-90,90', 'gt:south']]);
        $width = (float) $bounds['east'] - (float) $bounds['west'];
        $height = (float) $bounds['north'] - (float) $bounds['south'];
        abort_if($width > config('catalog.map_max_span') || $height > config('catalog.map_max_span'), 422, 'Zoom in to search a smaller map area.');
        $sample = $this->filtered($filters)->whereRaw('loc.public_point && ST_MakeEnvelope(?,?,?,?,4326)', [$bounds['west'], $bounds['south'], $bounds['east'], $bounds['north']])
            ->select(['l.id', 'p.slug', 'loc.public_point'])->orderByDesc('l.id')->limit(2001);
        $cell = max($width, $height) / (int) config('catalog.map_grid_cells');
        $clusters = DB::query()->fromSub($sample, 'sample')->selectRaw('ST_X(ST_Centroid(ST_Collect(public_point))) AS longitude, ST_Y(ST_Centroid(ST_Collect(public_point))) AS latitude, COUNT(*) AS count, MIN(slug) AS slug')->groupByRaw('ST_SnapToGrid(public_point, ?)', [$cell])->limit((int) config('catalog.map_limit') + 1)->get();
        $sampleCount = $clusters->sum('count');
        $truncated = $clusters->count() > config('catalog.map_limit') || $sampleCount >= 2001;

        return ApiResponse::success(['clusters' => $clusters->take(config('catalog.map_limit'))->values()->map(function ($row) {
            if ($row->count > 1) {
                $row->slug = null;
            }

            return $row;
        }), 'truncated' => $truncated, 'coordinate_notice' => 'Approximate locations are generalized. Exact locations appear only with publication authorization.']);
    }
}
