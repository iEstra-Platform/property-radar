<?php

namespace App\Modules\Catalog\Presentation;

use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class HomeLocationsController
{
    public function __invoke(): JsonResponse
    {
        $configuration = config('catalog.home_locations');
        $locations = DB::table('geography_cities as cities')
            ->join('geography_provinces as provinces', 'provinces.id', '=', 'cities.province_id')
            ->where('provinces.name', $configuration['province'])
            ->whereIn('cities.name', array_slice($configuration['cities'], 0, 20))
            ->orderBy('cities.name')
            ->orderBy('cities.public_id')
            ->limit(20)
            ->get(['cities.public_id', 'cities.name']);

        return ApiResponse::success($locations->map(ApiResponse::publicIdentifier(...)));
    }
}
