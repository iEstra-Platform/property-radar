<?php

namespace App\Modules\PropertyRadar\Application;

use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PropertyDetails
{
    public function __construct(private DiscoveryQuery $discovery) {}

    public function visible(string $slug): \stdClass
    {
        return $this->discovery->published()->where('p.slug', $slug)->select(['p.id', 'p.public_id', 'p.slug'])->firstOrFail();
    }

    public function detail(Request $request, string $slug): JsonResponse
    {
        $request->validate(['listing' => ['nullable', 'ulid']]);
        $q = $this->discovery->published()->where('p.slug', $slug);
        if ($request->filled('listing')) {
            $q->where('l.public_id', $request->input('listing'));
        }
        $listing = $q->orderByDesc('l.published_at')->orderByDesc('l.id')->select(['l.id', 'l.public_id', 'l.title', 'l.description', 'l.asking_price_minor', 'l.currency', 'l.transaction_type', 'l.rental_period', 'l.status', 'l.original_url', 'l.foreclosed', 'l.bank_acquired', 'l.government_acquired', 'l.resale', 'l.distressed', 'l.distress_evidence_url', 'l.last_checked_at', 'l.expires_at', 'p.id as property_internal', 'p.public_id as property_id', 'p.slug', 'p.title as property_title', 'p.lot_area', 'p.floor_area', 'p.bedrooms', 'p.bathrooms', 't.name as property_type', 's.name as source', 'c.name as city', 'b.name as barangay', 'loc.coordinate_precision'])
            ->selectRaw("EXISTS (SELECT 1 FROM users u WHERE u.id=l.contact_user_id AND u.status='active' AND u.email_verified_at IS NOT NULL) AS inquiry_available")
            ->selectRaw('ST_X(loc.public_point) AS longitude, ST_Y(loc.public_point) AS latitude')->firstOrFail();
        $media = DB::table('property_media')->where('property_id', $listing->property_internal)->where('status', 'ready')->whereRaw('length(trim(reuse_authorization)) > 0')->orderBy('sort_order')->orderBy('id')->cursorPaginate(8, ['id', 'public_id', 'alt', 'reuse_authorization', 'sort_order']);
        $listing->media_next_cursor = $media->nextCursor()?->encode();
        $listing->media = collect($media->items())->map(fn ($m) => ['id' => $m->public_id, 'alt' => $m->alt, 'reuse_authorization' => $m->reuse_authorization, 'url' => '/api/v1/properties/media/'.$m->public_id.'/display', 'thumbnail_url' => '/api/v1/properties/media/'.$m->public_id.'/thumb']);
        $listing->features = DB::table('property_feature_values as v')->join('property_features as f', 'f.id', '=', 'v.feature_id')->where('v.property_id', $listing->property_internal)->where('f.active', true)->orderBy('f.name')->limit(50)->get(['f.name', 'v.value']);
        $listing->contact = DB::table('listing_contacts')->where('listing_id', $listing->id)->where('publication_authorized', true)->first(['name', 'email', 'phone']);
        $listing->asset = DB::table('acquired_asset_inventory')->where('listing_id', $listing->id)->first(['institution', 'occupancy_status', 'property_condition', 'payment_terms', 'source_document_url', 'restrictions', 'appraised_value_minor', 'appraisal_source_url']);
        $auction = DB::table('auctions')->where('listing_id', $listing->id)->first(['id', 'public_id', 'institution', 'minimum_bid_minor', 'appraised_value_minor', 'appraisal_source_url', 'payment_terms', 'source_document_url', 'restrictions']);
        if ($auction) {
            $auction->schedules = DB::table('auction_schedules')->where('auction_id', $auction->id)->where('status', 'scheduled')->where('deadline_at', '>', now())->orderBy('deadline_at')->limit(5)->get(['public_id as id', 'starts_at', 'deadline_at', 'venue', 'status']);
            $auction = ApiResponse::publicIdentifier($auction);
        }
        $listing->auction = $listing->transaction_type === 'auction' ? $auction : null;
        if (! $listing->foreclosed && ! $listing->bank_acquired && ! $listing->government_acquired) {
            $listing->asset = null;
        }
        unset($listing->property_internal);

        return ApiResponse::success(ApiResponse::publicIdentifier($listing));
    }

    public function media(string $slug): JsonResponse
    {
        $property = $this->visible($slug);

        return ApiResponse::page(DB::table('property_media')->where('property_id', $property->id)->where('status', 'ready')->whereRaw('length(trim(reuse_authorization)) > 0')->orderBy('sort_order')->orderBy('id')->cursorPaginate(8, ['id', 'public_id', 'alt', 'reuse_authorization', 'sort_order']), function ($row) {
            $row = ApiResponse::publicIdentifier($row);
            $row->url = '/api/v1/properties/media/'.$row->id.'/display';

            return $row;
        });
    }

    public function offers(Request $request, string $slug): JsonResponse
    {
        $this->visible($slug);
        $filters = $this->discovery->filters($request);

        return ApiResponse::page($this->discovery->lightweight($this->discovery->published()->where('p.slug', $slug))->orderByDesc('l.published_at')->orderByDesc('l.id')->cursorPaginate((int) $filters['per_page']), function ($row) {
            $row = ApiResponse::publicIdentifier($row);
            unset($row->price_sort,$row->price_sort_high,$row->thumbnail_id);

            return $row;
        });
    }

    public function history(Request $request, string $listing): JsonResponse
    {
        $filters = $this->discovery->filters($request);
        $offer = $this->discovery->published()->where('l.public_id', $listing)->first(['l.id']);
        abort_unless($offer !== null, 404);

        return ApiResponse::page(DB::table('listing_price_history')->where('listing_id', $offer->id)->orderByDesc('recorded_at')->orderByDesc('id')->cursorPaginate((int) $filters['per_page'], ['id', 'public_id', 'amount_minor', 'currency', 'recorded_at']), ApiResponse::publicIdentifier(...));
    }

    public function comparison(Request $request): JsonResponse
    {
        $input = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:4'], 'ids.*' => ['ulid', 'distinct']]);
        // At most four independent physical properties, one currently public offer per property.
        $latest = $this->discovery->published()->whereIn('p.public_id', $input['ids'])->selectRaw('MAX(l.id) AS id')->groupBy('p.id');

        return ApiResponse::success($this->discovery->lightweight($this->discovery->published()->whereIn('l.id', $latest))->get()->map(function ($row) {
            $row = ApiResponse::publicIdentifier($row);
            unset($row->price_sort,$row->price_sort_high,$row->thumbnail_id);

            return $row;
        }));
    }
}
