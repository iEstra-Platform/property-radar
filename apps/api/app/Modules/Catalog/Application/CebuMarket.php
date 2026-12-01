<?php

namespace App\Modules\Catalog\Application;

use Illuminate\Database\Query\Builder;

final class CebuMarket
{
    public static function constrain(Builder $query, string $cityColumn): void
    {
        $config = config('catalog.home_locations');
        $query->whereExists(function (Builder $city) use ($cityColumn, $config) {
            $city->selectRaw('1')->from('geography_cities as market_city')
                ->join('geography_regions as market_region', 'market_region.id', '=', 'market_city.region_id')
                ->leftJoin('geography_provinces as market_province', 'market_province.id', '=', 'market_city.province_id')
                ->whereColumn('market_city.id', $cityColumn)
                ->where(function (Builder $place) use ($config) {
                    $place->where('market_province.name', $config['province'])
                        ->orWhere(function (Builder $independent) use ($config) {
                            $independent->whereNull('market_city.province_id')
                                ->whereIn('market_region.name', $config['regions'])
                                ->whereIn('market_city.name', $config['independent_cities']);
                        });
                });
        });
    }
}
