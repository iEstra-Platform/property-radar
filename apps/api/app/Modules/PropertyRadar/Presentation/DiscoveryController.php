<?php

namespace App\Modules\PropertyRadar\Presentation;

use App\Modules\Identity\Application\SavedProperties;
use App\Modules\Identity\Domain\FeatureEntitlements;
use App\Modules\PropertyRadar\Application\DiscoveryQuery;
use App\Modules\PropertyRadar\Application\ListingReports;
use App\Modules\PropertyRadar\Application\PropertyDetails;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DiscoveryController
{
    public function __construct(private DiscoveryQuery $query, private PropertyDetails $details, private SavedProperties $saved, private ListingReports $reports, private FeatureEntitlements $features) {}

    public function index(Request $request): JsonResponse
    {
        return $this->query->feed($request);
    }

    public function map(Request $request): JsonResponse
    {
        return $this->query->map($request);
    }

    public function comparison(Request $request): JsonResponse
    {
        return $this->details->comparison($request);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        return $this->details->detail($request, $slug);
    }

    public function media(Request $request, string $slug): JsonResponse
    {
        return $this->details->media($slug);
    }

    public function offers(Request $request, string $slug): JsonResponse
    {
        return $this->details->offers($request, $slug);
    }

    public function history(Request $request, string $id): JsonResponse
    {
        return $this->details->history($request, $id);
    }

    public function save(Request $request, string $id): JsonResponse
    {
        $property = $this->query->published()->where('p.public_id', $id)->first(['p.public_id']);
        abort_unless($property !== null, 404);
        $data = $request->validate(['saved' => ['required', 'boolean']]);
        $this->saved->set($request->user(), $property->public_id, (bool) $data['saved']);

        return ApiResponse::success(['message' => $data['saved'] ? 'Property saved.' : 'Property removed from saved properties.']);
    }

    public function unsave(Request $request, string $id): JsonResponse
    {
        $request->validate(['id' => ['sometimes', 'ulid']]);
        abort_unless(DB::table('saved_property_references')->where('user_id', $request->user()->id)->where('property_public_id', $id)->exists(), 404);
        $this->saved->set($request->user(), $id, false);

        return ApiResponse::success(['message' => 'Property removed from saved properties.']);
    }

    public function report(Request $request, string $id): JsonResponse
    {
        $this->reports->create($request->user(), $id, $request->all());

        return ApiResponse::success(['message' => 'Your report was received for review.'], 201);
    }

    public function saved(Request $request): JsonResponse
    {
        abort_unless($this->features->allows($request->user(), 'saved_properties'), 403);
        $q = DB::table('saved_property_references as r')->leftJoin('properties as p', 'p.public_id', '=', 'r.property_public_id')->where('r.user_id', $request->user()->id)->select(['r.id', 'r.public_id', 'r.property_public_id as property_id', 'r.created_at', 'p.slug']);
        $q->selectSub($this->query->published()->whereColumn('p.public_id', 'r.property_public_id')->limit(1)->select('p.title'), 'title');

        return ApiResponse::page($q->orderByDesc('r.id')->cursorPaginate(24), ApiResponse::publicIdentifier(...));
    }
}
