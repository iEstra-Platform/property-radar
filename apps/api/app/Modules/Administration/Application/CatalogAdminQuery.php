<?php

namespace App\Modules\Administration\Application;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CatalogAdminQuery
{
    public function index(Request $request, string $resource): JsonResponse
    {
        [$query,$sorts,$search,$status] = $this->resource($resource);
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'per_page' => ['sometimes', 'integer', Rule::in(config('catalog.admin_page_sizes'))], 'q' => ['nullable', 'string', 'max:120'], 'sort' => ['nullable', Rule::in(array_keys($sorts))], 'direction' => ['nullable', Rule::in(['asc', 'desc'])], 'status' => ['nullable', 'string', 'max:24'], 'listing_id' => ['nullable', 'ulid']]);
        if (! empty($data['q'])) {
            $query->where($search, 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        if (! empty($data['status'])) {
            abort_unless($status !== null, 422, 'This table has no status filter.');
            $query->where($status, $data['status']);
        }
        if (! empty($data['listing_id'])) {
            abort_unless(in_array($resource, ['listing-history', 'listing-verification', 'reported-listings'], true), 422);
            $query->where($resource === 'listing-history' ? 'history.listing_id' : 'l.public_id', $data['listing_id']);
        }
        $column = $sorts[$data['sort'] ?? array_key_first($sorts)];
        $query->orderBy($column, $data['direction'] ?? 'desc');
        // Public identifiers are unique deterministic tie-breakers for offset grids.
        $query->orderBy('id', $data['direction'] ?? 'desc');
        $page = $query->simplePaginate((int) ($data['per_page'] ?? 25), ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => ['request_id' => $request->attributes->get('request_id')], 'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => null, 'has_more' => $page->hasMorePages()]]);
    }

    /** @return array{Builder,array<string,string>,string,?string} */
    private function resource(string $resource): array
    {
        return match ($resource) {
            'properties' => [DB::table('properties as p')->join('property_types as t', 't.id', '=', 'p.property_type_id')->select(['p.public_id as id', 'p.title', 'p.slug', 'p.canonical_reference', 't.name as property_type', 'p.lot_area', 'p.floor_area', 'p.bedrooms', 'p.archived_at', 'p.created_at']), ['created_at' => 'p.created_at', 'title' => 'p.title', 'lot_area' => 'p.lot_area'], 'p.title', null],
            'listings','foreclosures' => [$this->listings($resource === 'foreclosures'), ['created_at' => 'l.created_at', 'title' => 'l.title', 'status' => 'l.status', 'asking_price_minor' => 'l.asking_price_minor'], 'l.title', 'l.status'],
            'auctions' => [DB::table('auctions as a')->join('property_listings as l', 'l.id', '=', 'a.listing_id')->where('l.transaction_type', 'auction')->select(['a.public_id as id', 'l.public_id as listing_id', 'l.title', 'a.institution', 'a.minimum_bid_minor', 'l.status', 'a.created_at'])->selectSub(DB::table('auction_schedules as sch')->whereColumn('sch.auction_id', 'a.id')->where('sch.status', 'scheduled')->where('sch.deadline_at', '>', now())->selectRaw('MIN(deadline_at)'), 'deadline_at'), ['created_at' => 'a.created_at', 'institution' => 'a.institution', 'minimum_bid_minor' => 'a.minimum_bid_minor', 'deadline_at' => 'deadline_at'], 'l.title', 'l.status'],
            'property-types' => [DB::table('property_types')->select(['public_id as id', 'key', 'name', 'category', 'active', 'created_at']), ['name' => 'name', 'created_at' => 'created_at'], 'name', null],
            'sources' => [DB::table('property_sources')->select(['public_id as id', 'name', 'website_url', 'reuse_authorization', 'active', 'created_at']), ['name' => 'name', 'created_at' => 'created_at'], 'name', null],
            'features' => [DB::table('property_features')->select(['public_id as id', 'key', 'name', 'active', 'created_at']), ['name' => 'name', 'created_at' => 'created_at'], 'name', null],
            'locations' => [DB::table('geographic_places')->select(['public_id as id', 'name', 'level', 'psgc_code', 'parent_id', 'official_source_url', 'revision_date']), ['name' => 'name', 'level' => 'level', 'psgc_code' => 'psgc_code'], 'name', null],
            'listing-verification' => [DB::table('property_listings as l')->select(['l.public_id as id', 'l.title', 'l.status', 'l.last_checked_at', 'l.original_url', 'l.created_at'])->whereIn('l.status', ['pending_verification', 'published', 'rejected']), ['created_at' => 'l.created_at', 'status' => 'l.status', 'last_checked_at' => 'l.last_checked_at'], 'l.title', 'l.status'],
            'reported-listings' => [DB::table('listing_reports as r')->join('property_listings as l', 'l.id', '=', 'r.listing_id')->select(['r.public_id as id', 'l.public_id as listing_id', 'l.title', 'r.category', 'r.statement', 'r.status', 'r.review_reason', 'r.created_at']), ['created_at' => 'r.created_at', 'status' => 'r.status', 'category' => 'r.category'], 'l.title', 'r.status'],
            'listing-history' => [$this->history(), ['recorded_at' => 'recorded_at', 'event' => 'event'], 'title', 'status'],
            default => abort(404)
        };
    }

    private function listings(bool $foreclosures): Builder
    {
        $q = DB::table('property_listings as l')->join('properties as p', 'p.id', '=', 'l.property_id')->join('property_sources as s', 's.id', '=', 'l.source_id')->select(['l.public_id as id', 'p.public_id as property_id', 'p.title as property_title', 'l.title', 'l.external_reference', 's.name as source', 'l.transaction_type', 'l.status', 'l.asking_price_minor', 'l.last_checked_at', 'l.created_at']);

        return $foreclosures ? $q->where(fn (Builder $sub) => $sub->where('l.foreclosed', true)->orWhere('l.bank_acquired', true)->orWhere('l.government_acquired', true)) : $q;
    }

    private function history(): Builder
    {
        $prices = DB::table('listing_price_history as h')->join('property_listings as l', 'l.id', '=', 'h.listing_id')->select(['h.public_id as id', 'l.public_id as listing_id', 'l.title', 'h.amount_minor', 'h.reason', 'h.recorded_at'])->selectRaw("'price'::text AS event,NULL::text AS status,NULL::text AS previous_status");
        $statuses = DB::table('listing_status_history as h')->join('property_listings as l', 'l.id', '=', 'h.listing_id')->select(['h.public_id as id', 'l.public_id as listing_id', 'l.title'])->selectRaw('NULL::bigint AS amount_minor')->addSelect(['h.reason', 'h.recorded_at'])->selectRaw("'status'::text AS event")->addSelect(['h.status', 'h.previous_status']);

        return DB::query()->fromSub($prices->unionAll($statuses), 'history')->select('*');
    }
}
