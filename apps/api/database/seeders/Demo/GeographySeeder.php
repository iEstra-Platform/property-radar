<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Shared reference geography; existing rows are never modified or deleted. */
final class GeographySeeder
{
    public function create(string $batch): void
    {
        $regionNames = ['Central Visayas', 'Region VII', 'Region VII (Central Visayas)'];
        $regions = DB::table('geography_regions')->whereIn('name', $regionNames)->limit(2)->get(['id', 'public_id']);
        if ($regions->count() > 1) {
            throw new RuntimeException('Multiple Central Visayas regions exist; review geography before demo seeding.');
        }
        $region = $regions->first();
        if (! $region) {
            $id = DB::table('geography_regions')->insertGetId(['name' => 'Central Visayas', 'official_source_url' => 'https://psa.gov.ph/classification/psgc']);
            $region = DB::table('geography_regions')->where('id', $id)->first(['id', 'public_id']);
            $this->track($batch, 'geography_regions', $region->public_id, true);
        } else {
            $this->track($batch, 'geography_regions', $region->public_id, false);
        }
        $provinces = DB::table('geography_provinces')->where('region_id', $region->id)->where('name', 'Cebu')->limit(2)->get(['id', 'public_id']);
        if ($provinces->count() > 1) {
            throw new RuntimeException('Multiple Cebu provinces exist in the region; review geography before demo seeding.');
        }
        $province = $provinces->first();
        if (! $province) {
            $id = DB::table('geography_provinces')->insertGetId(['region_id' => $region->id, 'name' => 'Cebu', 'official_source_url' => 'https://psa.gov.ph/classification/psgc']);
            $province = DB::table('geography_provinces')->where('id', $id)->first(['id', 'public_id']);
            $this->track($batch, 'geography_provinces', $province->public_id, true);
        } else {
            $this->track($batch, 'geography_provinces', $province->public_id, false);
        }
        $cities = [
            ['Cebu City', ['Cebu City', 'City of Cebu'], true],
            ['Mandaue City', ['Mandaue City', 'City of Mandaue'], true],
            ['Lapu-Lapu City', ['Lapu-Lapu City', 'City of Lapu-Lapu'], true],
            ['Talisay City', ['Talisay City', 'City of Talisay'], false],
            ['Minglanilla', ['Minglanilla'], false], ['Consolacion', ['Consolacion'], false],
            ['Liloan', ['Liloan'], false], ['Cordova', ['Cordova'], false],
            ['Naga', ['Naga', 'City of Naga'], false], ['Danao', ['Danao', 'City of Danao'], false],
        ];
        foreach ($cities as [$name, $aliases, $independent]) {
            $matches = DB::table('geography_cities')->where('region_id', $region->id)->whereIn('name', $aliases)->limit(2)->get(['id', 'public_id', 'province_id']);
            if ($matches->count() > 1) {
                throw new RuntimeException('Ambiguous local geography for '.$name.'; review before demo seeding.');
            }
            $city = $matches->first();
            $expectedProvince = $independent ? null : $province->id;
            if ($city && (string) ($city->province_id ?? '') !== (string) ($expectedProvince ?? '')) {
                throw new RuntimeException('Existing geography for '.$name.' has a different hierarchy; no changes were made.');
            }
            if (! $city) {
                $id = DB::table('geography_cities')->insertGetId(['region_id' => $region->id, 'province_id' => $expectedProvince, 'name' => $name, 'official_source_url' => 'https://psa.gov.ph/classification/psgc']);
                $city = DB::table('geography_cities')->where('id', $id)->first(['public_id']);
                $this->track($batch, 'geography_cities', $city->public_id, true);
            } else {
                $this->track($batch, 'geography_cities', $city->public_id, false);
            }
        }
    }

    private function track(string $batch, string $resource, string $publicId, bool $created): void
    {
        // Each batch records reuse; only the creating batch owns a shared row.
        DB::table('demo_seed_records')->insertOrIgnore(['batch_id' => $batch, 'resource' => $resource, 'record_id' => $publicId, 'created_by_batch' => $created]);
    }
}
