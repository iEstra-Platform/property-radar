<?php

namespace App\Modules\Administration\Presentation;

use App\Modules\Administration\Application\CatalogAdminQuery;
use App\Modules\Catalog\Application\CatalogRead;
use App\Modules\Catalog\Application\CatalogTaxonomy;
use App\Modules\Catalog\Application\ListingWriter;
use App\Modules\Catalog\Application\PropertyWriter;
use App\Modules\Geography\Application\Places;
use App\Modules\PropertyRadar\Application\ListingReports;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CatalogAdminController
{
    public function __construct(private CatalogAdminQuery $query, private CatalogRead $read, private PropertyWriter $properties, private ListingWriter $listings, private CatalogTaxonomy $taxonomy, private Places $places, private ListingReports $reports) {}

    public function index(Request $request, string $resource): JsonResponse
    {
        return $this->query->index($request, $resource);
    }

    public function show(Request $request, string $resource, string $id): JsonResponse
    {
        $data = match ($resource) {
            'properties' => $this->read->property($id),'listings','foreclosures','listing-verification' => $this->read->listing($id), 'auctions' => $this->read->listing(DB::table('auctions as a')->join('property_listings as l', 'l.id', '=', 'a.listing_id')->where('a.public_id', $id)->value('l.public_id') ?? abort(404)),default => abort(404)
        };

        return ApiResponse::success($data);
    }

    public function save(Request $request, string $resource, ?string $id = null): JsonResponse
    {
        $public = match ($resource) {
            'properties' => $this->properties->save($request->user(), $request->all(), $id),'listings','foreclosures' => $this->listings->save($request->user(), $request->all(), $id),'locations' => $this->places->save($request->user(), $request->all(), $id),'property-types','sources','features' => $this->taxonomy->save($request->user(), $resource, $request->all(), $id),default => abort(404)
        };

        return ApiResponse::success(['id' => $public, 'message' => 'Saved.'], $id ? 200 : 201);
    }

    public function remove(Request $request, string $resource, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        match ($resource) {
            'properties' => $this->properties->archive($request->user(), $id, $data['reason']),'locations' => $this->places->remove($request->user(), $id, $data['reason']),default => abort(404)
        };

        return ApiResponse::success(['message' => 'Removed from active use. History is retained.']);
    }

    public function transition(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(config('catalog.transitions')))], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->listings->transition($request->user(), $id, $data['status'], $data['reason']);

        return ApiResponse::success(['message' => 'Listing status updated.']);
    }

    public function verify(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['verified', 'rejected'])], 'evidence_url' => ['required', 'url:https', 'max:2000'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->listings->verify($request->user(), $id, $data['status'], $data['evidence_url'], $data['reason']);

        return ApiResponse::success(['message' => 'Verification recorded.']);
    }

    public function review(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['resolved', 'dismissed'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->reports->review($request->user(), $id, $data['status'], $data['reason']);

        return ApiResponse::success(['message' => 'Report reviewed.']);
    }
}
