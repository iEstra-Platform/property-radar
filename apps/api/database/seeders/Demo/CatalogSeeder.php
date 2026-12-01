<?php

namespace Database\Seeders\Demo;

use App\Modules\CondoRadar\Infrastructure\RefreshDevelopmentSummary;
use App\Modules\Demo\Application\DemoGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Fictional inventory for an explicitly guarded local batch. */
final class CatalogSeeder
{
    public function __construct(private DemoGuard $guard) {}

    /** @return array{properties:int,developments:int} */
    public function create(string $batch): array
    {
        $this->guard->assertSafe();
        $record = DB::table('demo_seed_batches')->where('id', $batch)->where('status', 'completed')->lockForUpdate()->first();
        if (! $record) {
            throw new RuntimeException('A completed demo batch is required.');
        }
        $tag = substr($batch, -10);
        if (DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'property_sources')->exists()) {
            // Correct the original generated labels only; never overwrite edits.
            foreach (['property_sources' => 'listing source', 'condo_sources' => 'condo source', 'condo_developers' => 'developer'] as $table => $kind) {
                DB::table($table)->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', $table)->where('created_by_batch', true)->select('record_id'))
                    ->where('name', 'Demo — fictional '.$kind.' '.$tag)->update(['name' => 'Demo — fictional '.$kind]);
            }
            $developmentIds = DB::table('condo_developments')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'condo_developments')->where('created_by_batch', true)->whereNull('removed_at')->select('record_id'))->orderBy('id')->pluck('id');
            foreach ($developmentIds as $developmentId) {
                (new RefreshDevelopmentSummary((int) $developmentId))->handle();
            }

            return ['properties' => DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'properties')->count(), 'developments' => DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'condo_developments')->count()];
        }
        $owner = DB::table('users')->where('email', 'broker@demo.example.test')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'users')->whereNull('removed_at')->select('record_id'))->first();
        $reviewer = DB::table('users')->where('email', 'reviewer@demo.example.test')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'users')->whereNull('removed_at')->select('record_id'))->first();
        $cities = DB::table('geography_cities')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'geography_cities')->select('record_id'))->orderBy('name')->get(['id', 'region_id', 'province_id']);
        $types = DB::table('property_types')->where('active', true)->orderBy('key')->get(['id', 'category']);
        if (! $owner || ! $reviewer || $cities->isEmpty() || $types->isEmpty()) {
            throw new RuntimeException('The batch requires its registered broker, reviewer, geography and configured property types.');
        }
        $url = 'https://demo.example.test';
        $source = $this->insert($batch, 'property_sources', ['name' => 'Demo — fictional listing source', 'website_url' => $url, 'reuse_authorization' => 'Fictional local fixture, not a real listing or licensed external source.', 'active' => true]);
        $condoSource = $this->insert($batch, 'condo_sources', ['name' => 'Demo — fictional condo source', 'url' => $url, 'source_type' => 'developer', 'reuse_authorization' => 'Fictional local fixture, not a real development or external source.', 'active' => true]);
        $developer = $this->insert($batch, 'condo_developers', ['name' => 'Demo — fictional developer', 'slug' => 'demo-developer-'.$tag, 'status' => 'active']);
        $propertyCount = $record->profile === 'small' ? 12 : 24;
        $developmentCount = $record->profile === 'small' ? 10 : 16;
        $at = $record->reference_date.' 12:00:00+00';
        for ($i = 1; $i <= $propertyCount; $i++) {
            $city = $cities[($i - 1) % $cities->count()];
            $reference = 'demo-'.$tag.'-property-'.$i;
            $type = $types[($i - 1) % $types->count()];
            $residential = $type->category === 'residential';
            $property = $this->insert($batch, 'properties', ['canonical_reference' => $reference, 'slug' => $reference, 'title' => 'Demo — fictional property '.$i, 'property_type_id' => $type->id, 'lot_area' => 80 + $i * 5, 'floor_area' => $type->category === 'land' || $i % 7 === 0 ? null : 55 + $i * 3, 'bedrooms' => $residential && $i % 6 !== 0 ? $i % 5 : null, 'bathrooms' => $residential ? 1 + $i % 3 : null, 'created_by' => $owner->id]);
            $this->insert($batch, 'property_locations', ['property_id' => $property, 'region_id' => $city->region_id, 'province_id' => $city->province_id, 'city_id' => $city->id, 'coordinate_precision' => 'unknown']);
            $rent = $i % 3 === 0;
            $price = $i % 5 === 0 ? null : ($rent ? 1200000 + $i * 100000 : 150000000 + $i * 17000000);
            $listing = $this->insert($batch, 'property_listings', ['property_id' => $property, 'source_id' => $source, 'contact_user_id' => $owner->id, 'external_reference' => $reference, 'original_url' => $url.'/fictional/'.$i, 'title' => 'Demo — fictional listing '.$i, 'description' => 'Fictional development fixture; not a real property offer.', 'transaction_type' => $rent ? 'rent' : 'sale', 'rental_period' => $rent ? 'month' : null, 'status' => 'published', 'asking_price_minor' => $price, 'last_checked_at' => $at, 'published_at' => $at, 'created_by' => $owner->id, 'verified_property_revision' => 1]);
            $this->insert($batch, 'listing_verifications', ['listing_id' => $listing, 'status' => 'verified', 'evidence_url' => $url.'/fictional/'.$i, 'reason' => 'Fictional local fixture verification.', 'reviewer_id' => $reviewer->id, 'property_revision' => 1, 'checked_at' => $at]);
            $this->insert($batch, 'listing_price_history', ['listing_id' => $listing, 'amount_minor' => $price, 'reason' => 'Fictional local fixture price.', 'actor_id' => $reviewer->id, 'recorded_at' => $at]);
            $this->insert($batch, 'listing_status_history', ['listing_id' => $listing, 'status' => 'published', 'reason' => 'Fictional local fixture publication.', 'actor_id' => $reviewer->id, 'recorded_at' => $at]);
        }
        for ($i = 1; $i <= $developmentCount; $i++) {
            $city = $cities[($i - 1) % $cities->count()];
            $development = $this->insert($batch, 'condo_developments', ['developer_id' => $developer, 'status_source_id' => $condoSource, 'city_id' => $city->id, 'name' => 'Demo — fictional development '.$i, 'slug' => 'demo-'.$tag.'-development-'.$i, 'description' => 'Fictional local fixture; not an actual development.', 'status' => $i % 2 ? 'pre_selling' : 'under_construction', 'is_published' => true, 'last_verified_at' => $at]);
            $tower = $this->insert($batch, 'condo_towers', ['development_id' => $development, 'name' => 'Demo tower '.$i, 'status' => 'pre_selling']);
            $unit = $this->insert($batch, 'condo_unit_types', ['development_id' => $development, 'tower_id' => $tower, 'name' => 'Demo unit type', 'bedrooms' => $i % 3, 'bathrooms' => 1, 'floor_area_sqm' => 24 + $i]);
            $price = 200000000 + $i * 10000000;
            $offer = $this->insert($batch, 'condo_offers', ['unit_type_id' => $unit, 'source_id' => $condoSource, 'title' => 'Demo — fictional offer '.$i, 'status' => 'available', 'price_minor' => $price, 'source_url' => $url.'/fictional-condo/'.$i, 'verified_at' => $at]);
            $this->insert($batch, 'condo_offer_price_history', ['offer_id' => $offer, 'price_minor' => $price, 'source_id' => $condoSource, 'effective_at' => $record->reference_date, 'recorded_at' => $at]);
            (new RefreshDevelopmentSummary($development))->handle();
        }

        return ['properties' => $propertyCount, 'developments' => $developmentCount];
    }

    /** @param array<string,mixed> $values */
    private function insert(string $batch, string $table, array $values): int
    {
        $id = (int) DB::table($table)->insertGetId($values);
        $public = DB::table($table)->where('id', $id)->value('public_id');
        DB::table('demo_seed_records')->insert(['batch_id' => $batch, 'resource' => $table, 'record_id' => $public, 'created_by_batch' => true]);

        return $id;
    }
}
