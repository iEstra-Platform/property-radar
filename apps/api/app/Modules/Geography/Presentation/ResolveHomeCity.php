<?php

namespace App\Modules\Geography\Presentation;

use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ResolveHomeCity
{
    private const NAMES = [
        '30758251B44889135236977' => ['Cebu City', 'City of Cebu'], '30758251B92617172480237' => ['Mandaue City', 'City of Mandaue'],
        '30758251B79263204396093' => ['Lapu-Lapu City', 'City of Lapu-Lapu'], '30758251B64510927807876' => ['Consolacion'],
        '30758251B86533440533220' => ['Cordova'], '30758251B84060605893793' => ['Danao City', 'City of Danao'],
        '30758251B22390909973267' => ['Minglanilla'], '30758251B71097287635299' => ['Talisay City', 'City of Talisay'],
        '30758251B78513601653277' => ['Liloan'], '30758251B29828848489028' => ['Naga City', 'City of Naga'],
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate(['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180', 'accuracy' => 'required|numeric|gt:0|max:1000']);
        $boundaries = Cache::rememberForever('geography:home-boundaries:v1', function () {
            $file = json_decode(file_get_contents(database_path('data/cebu-admin3-2020.geojson')), true, flags: JSON_THROW_ON_ERROR);
            $features = [];
            foreach ($file['features'] as $feature) {
                $id = $feature['properties']['shapeID'];
                if (isset(self::NAMES[$id])) {
                    $features[] = ['shape_id' => $id, 'geometry' => $feature['geometry']];
                }
            }

            return json_encode($features, JSON_THROW_ON_ERROR);
        });
        $rows = DB::select(<<<'SQL'
            WITH boundaries AS (
              SELECT shape_id, ST_SetSRID(ST_GeomFromGeoJSON(geometry::text), 4326)::geography AS area
              FROM jsonb_to_recordset(?::jsonb) AS f(shape_id text, geometry jsonb)
            ), sample AS (
              SELECT ST_Buffer(ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?) AS area
            )
            SELECT boundaries.shape_id, ST_Covers(boundaries.area, sample.area) AS contained
            FROM boundaries CROSS JOIN sample WHERE ST_Intersects(boundaries.area, sample.area)
        SQL, [$boundaries, $input['longitude'], $input['latitude'], $input['accuracy']]);
        if (count($rows) !== 1 || ! $rows[0]->contained) {
            return ApiResponse::success(['city' => null, 'reason' => 'uncertain_or_outside_coverage']);
        }
        $cities = DB::table('geography_cities as c')->join('geography_regions as r', 'r.id', '=', 'c.region_id')->leftJoin('geography_provinces as p', 'p.id', '=', 'c.province_id')
            ->whereIn('c.name', self::NAMES[$rows[0]->shape_id])->where(function ($q) {
                $q->where('p.name', 'Cebu')->orWhere(fn ($q) => $q->whereNull('c.province_id')->whereIn('r.name', ['Central Visayas', 'Region VII', 'Region VII (Central Visayas)']));
            })->limit(2)->get(['c.public_id', 'c.name']);
        if ($cities->count() !== 1) {
            return ApiResponse::success(['city' => null, 'reason' => 'city_unavailable']);
        }

        return ApiResponse::success(['city' => ['id' => $cities[0]->public_id, 'name' => $cities[0]->name], 'reason' => null]);
    }
}
