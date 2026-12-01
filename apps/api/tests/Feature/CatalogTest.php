<?php

namespace Tests\Feature;

use App\Modules\Catalog\Application\BulkActions;
use App\Modules\Catalog\Application\CatalogTaxonomy;
use App\Modules\Catalog\Application\ListingWriter;
use App\Modules\Catalog\Application\PropertyWriter;
use App\Modules\Catalog\Infrastructure\ExpireListings;
use App\Modules\Catalog\Infrastructure\ProcessPropertyMedia;
use App\Modules\Catalog\Infrastructure\TransitionListings;
use App\Modules\Geography\Application\Places;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithIdentity;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use InteractsWithIdentity,RefreshDatabase;

    private const PASSWORD = 'Fixture-password-123!';

    private User $owner;

    private User $reviewer;

    private string $city;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Queue::fake();
        $this->withCredentials();
        $this->withHeader('Origin', 'http://localhost:8080');
        $this->owner = $this->person('platform-owner');
        $this->login($this->owner, true);
        $this->reviewer = $this->person('content-administrator', ['two_factor_confirmed_at' => now()]);
        $region = app(Places::class)->save($this->owner, ['name' => 'Explicit fixture region', 'level' => 'region', 'reason' => 'Isolated geography fixture']);
        $this->city = app(Places::class)->save($this->owner, ['name' => 'Explicit fixture city', 'level' => 'city', 'parent_id' => $region, 'reason' => 'Isolated geography fixture']);
        $this->source = app(CatalogTaxonomy::class)->save($this->owner, 'sources', ['name' => 'Explicit fixture source', 'website_url' => 'https://example.com', 'reuse_authorization' => 'Isolated test fixture only; no real property source.', 'active' => true, 'reason' => 'Isolated authorized-source fixture']);
    }

    private function propertyInput(array $extra = []): array
    {
        return $extra + ['canonical_reference' => 'fixture-'.Str::ulid(), 'title' => 'Explicit fixture physical property', 'property_type_id' => DB::table('property_types')->where('key', 'house-and-lot')->value('public_id'), 'lot_area' => '150.00', 'floor_area' => '90.00', 'bedrooms' => 2, 'bathrooms' => 1, 'place_id' => $this->city, 'private_address' => 'PRIVATE-FIXTURE-ADDRESS', 'latitude' => '10.3157123', 'longitude' => '123.8854123', 'coordinate_precision' => 'approximate', 'coordinate_confidence' => '0.850', 'reason' => 'Isolated physical property fixture'];
    }

    private function property(array $extra = []): string
    {
        return app(PropertyWriter::class)->save($this->owner, $this->propertyInput($extra));
    }

    private function listingInput(string $property, array $extra = []): array
    {
        return $extra + ['property_id' => $property, 'source_id' => $this->source, 'external_reference' => 'fixture-ad-'.Str::ulid(), 'original_url' => 'https://example.com/fixture', 'title' => 'Explicit fixture listing', 'transaction_type' => 'sale', 'asking_price_minor' => 150000000, 'foreclosed' => false, 'bank_acquired' => false, 'government_acquired' => false, 'resale' => true, 'distressed' => false, 'reason' => 'Isolated advertisement fixture'];
    }

    private function listing(string $property, array $extra = [], bool $published = true): string
    {
        $writer = app(ListingWriter::class);
        $id = $writer->save($this->owner, $this->listingInput($property, $extra));
        if ($published) {
            $writer->transition($this->owner, $id, 'pending_verification', 'Submit isolated fixture for review');
            $writer->verify($this->reviewer, $id, 'verified', 'https://example.com/fixture', 'Independently checked isolated fixture');
            $writer->transition($this->owner, $id, 'published', 'Publish isolated fixture for test');
        }

        return $id;
    }

    public function test_property_crud_and_catalog_permissions(): void
    {
        $input = $this->propertyInput();
        $id = $this->postJson('/api/v1/admin/catalog/properties', $input)->assertCreated()->json('data.id');
        $this->getJson('/api/v1/admin/catalog/properties/'.$id)->assertOk()->assertJsonPath('data.private_address', 'PRIVATE-FIXTURE-ADDRESS');
        $input['title'] = 'Changed explicit fixture property';
        $this->putJson('/api/v1/admin/catalog/properties/'.$id, $input)->assertOk();
        $event = DB::table('audit_events')->where('action', 'catalog.property_updated')->first();
        $this->assertSame('Explicit fixture physical property', json_decode($event->previous_values, true)['title']);
        $this->assertSame('Changed explicit fixture property', json_decode($event->new_values, true)['title']);
        $this->assertSame('Isolated physical property fixture', $event->reason);
        $this->deleteJson('/api/v1/admin/catalog/properties/'.$id, ['reason' => 'Archive unused fixture property'])->assertOk();
        $this->assertNotNull(DB::table('properties')->where('public_id', $id)->value('archived_at'));
        $this->postJson('/api/v1/auth/logout');
        $this->login($this->person());
        $this->getJson('/api/v1/admin/catalog/properties')->assertForbidden();
        $this->postJson('/api/v1/admin/catalog/properties', $this->propertyInput())->assertForbidden();
    }

    public function test_home_locations_only_include_configured_cities_in_the_configured_province(): void
    {
        config(['catalog.home_locations' => ['province' => 'Fixture province', 'cities' => ['Fixture municipality']]]);
        $region = app(Places::class)->save($this->owner, ['name' => 'Another fixture region', 'level' => 'region', 'reason' => 'Test geography']);
        $province = app(Places::class)->save($this->owner, ['name' => 'Fixture province', 'level' => 'province', 'parent_id' => $region, 'reason' => 'Test geography']);
        $other = app(Places::class)->save($this->owner, ['name' => 'Other province', 'level' => 'province', 'parent_id' => $region, 'reason' => 'Test geography']);
        $expected = app(Places::class)->save($this->owner, ['name' => 'Fixture municipality', 'level' => 'city', 'parent_id' => $province, 'reason' => 'Test geography']);
        app(Places::class)->save($this->owner, ['name' => 'Fixture municipality', 'level' => 'city', 'parent_id' => $other, 'reason' => 'Test geography']);
        app(Places::class)->save($this->owner, ['name' => 'Unconfigured municipality', 'level' => 'city', 'parent_id' => $province, 'reason' => 'Test geography']);

        $this->getJson('/api/v1/catalog/home-locations')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $expected)->assertJsonPath('data.0.name', 'Fixture municipality');
    }

    public function test_home_locations_include_independent_cities_only_in_the_configured_region(): void
    {
        config(['catalog.home_locations' => ['province' => 'Fixture province', 'regions' => ['Fixture region'], 'independent_cities' => ['Fixture independent city'], 'cities' => ['Fixture independent city']]]);
        $region = app(Places::class)->save($this->owner, ['name' => 'Fixture region', 'level' => 'region', 'reason' => 'Test geography']);
        $other = app(Places::class)->save($this->owner, ['name' => 'Other fixture region', 'level' => 'region', 'reason' => 'Test geography']);
        $expected = app(Places::class)->save($this->owner, ['name' => 'Fixture independent city', 'level' => 'city', 'parent_id' => $region, 'reason' => 'Test geography']);
        app(Places::class)->save($this->owner, ['name' => 'Fixture independent city', 'level' => 'city', 'parent_id' => $other, 'reason' => 'Test geography']);

        $this->getJson('/api/v1/catalog/home-locations')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $expected);
    }

    public function test_location_lookup_disambiguates_duplicate_city_names_with_the_parent_name(): void
    {
        $region = app(Places::class)->save($this->owner, ['name' => 'Duplicate city region', 'level' => 'region', 'reason' => 'Isolated duplicate-name test']);
        $firstProvince = app(Places::class)->save($this->owner, ['name' => 'First fixture province', 'level' => 'province', 'parent_id' => $region, 'reason' => 'Isolated duplicate-name test']);
        $secondProvince = app(Places::class)->save($this->owner, ['name' => 'Second fixture province', 'level' => 'province', 'parent_id' => $region, 'reason' => 'Isolated duplicate-name test']);
        app(Places::class)->save($this->owner, ['name' => 'Duplicate fixture city', 'level' => 'city', 'parent_id' => $firstProvince, 'reason' => 'Isolated duplicate-name test']);
        app(Places::class)->save($this->owner, ['name' => 'Duplicate fixture city', 'level' => 'city', 'parent_id' => $secondProvince, 'reason' => 'Isolated duplicate-name test']);

        $response = $this->getJson('/api/v1/catalog/lookups/locations?q=Duplicate%20fixture%20city&level=city')->assertOk()->assertJsonCount(2, 'data');
        $parents = collect($response->json('data'))->pluck('parent_name')->sort()->values()->all();
        $this->assertSame(['First fixture province', 'Second fixture province'], $parents);
        $this->assertCount(2, collect($response->json('data'))->pluck('id')->unique());
        $this->getJson('/api/v1/catalog/lookups/locations?id='.$response->json('data.0.id'))->assertOk()->assertJsonPath('data.0.parent_name', $response->json('data.0.parent_name'));
    }

    public function test_physical_properties_are_shared_and_duplicate_advertisements_are_rejected(): void
    {
        $property = $this->property();
        $input = $this->listingInput($property);
        $this->postJson('/api/v1/admin/catalog/listings', $input)->assertCreated();
        $this->postJson('/api/v1/admin/catalog/listings', $input)->assertUnprocessable();
        $input['external_reference'] = 'another-explicit-fixture-ad';
        $this->postJson('/api/v1/admin/catalog/listings', $input)->assertCreated();
        $this->assertSame(1, DB::table('properties')->count());
        $this->assertSame(2, DB::table('property_listings')->count());
        $duplicate = $this->propertyInput(['canonical_reference' => DB::table('properties')->value('canonical_reference')]);
        $this->postJson('/api/v1/admin/catalog/properties', $duplicate)->assertUnprocessable();
    }

    public function test_cebu_market_feed_is_bounded_ordered_and_excludes_ineligible_sources(): void
    {
        $regionId = DB::table('geography_cities')->where('public_id', $this->city)->value('region_id');
        $provinceId = DB::table('geography_provinces')->insertGetId(['region_id' => $regionId, 'name' => 'Cebu']);
        DB::table('geography_cities')->where('public_id', $this->city)->update(['province_id' => $provinceId]);
        $property = $this->property();
        $ids = [];
        for ($i = 0; $i < 7; $i++) {
            $ids[] = $this->listing($property, ['title' => 'Cebu fixture '.$i]);
        }
        DB::table('property_listings')->whereIn('public_id', $ids)->update(['published_at' => '2026-01-01 00:00:00+00']);
        $draft = $this->listing($property, ['title' => 'Unpublished Cebu fixture'], false);
        $expected = array_reverse(array_slice($ids, 1));
        $result = $this->getJson('/api/v1/properties?market=cebu&per_page=6')->assertOk()->assertJsonCount(6, 'data');
        $this->assertSame($expected, array_column($result->json('data'), 'id'));
        $this->assertNotContains($draft, array_column($result->json('data'), 'id'));
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/properties?market=cebu&per_page=1')->assertOk();
        $queryCount = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->getJson('/api/v1/properties?market=cebu&per_page=6')->assertOk();
        $this->assertSame($queryCount, count(DB::getQueryLog()));
        DB::disableQueryLog();
        DB::table('property_sources')->where('public_id', $this->source)->update(['active' => false]);
        $this->getJson('/api/v1/properties?market=cebu&per_page=6')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/properties?market=unapproved')->assertUnprocessable();
    }

    public function test_lifecycle_requires_independent_current_verification_and_never_implies_sold(): void
    {
        $property = $this->property();
        $id = $this->listing($property, published: false);
        $this->postJson('/api/v1/admin/catalog/listings/'.$id.'/transition', ['status' => 'published', 'reason' => 'Invalid direct publication'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/catalog/listings/'.$id.'/transition', ['status' => 'pending_verification', 'reason' => 'Submit fixture for independent verification'])->assertOk();
        $this->postJson('/api/v1/admin/catalog/listings/'.$id.'/verify', ['status' => 'verified', 'evidence_url' => 'https://example.com/check', 'reason' => 'Attempt self verification fixture'])->assertForbidden();
        $this->postJson('/api/v1/admin/catalog/listings/'.$id.'/transition', ['status' => 'published', 'reason' => 'Attempt unverified fixture publication'])->assertUnprocessable();
        app(ListingWriter::class)->verify($this->reviewer, $id, 'verified', 'https://example.com/check', 'Independent fixture verification');
        $this->postJson('/api/v1/admin/catalog/listings/'.$id.'/transition', ['status' => 'published', 'reason' => 'Verified fixture publication'])->assertOk();
        $this->getJson('/api/v1/properties')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/admin/catalog/listings/'.$id.'/transition', ['status' => 'unavailable', 'reason' => 'Availability unknown in fixture'])->assertOk();
        $this->getJson('/api/v1/properties')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseMissing('listing_status_history', ['status' => 'sold']);
    }

    public function test_property_edits_invalidate_all_published_offers_with_set_based_history(): void
    {
        $property = $this->property();
        $this->listing($property);
        $this->listing($property);
        $input = $this->propertyInput(['canonical_reference' => DB::table('properties')->value('canonical_reference'), 'title' => 'Revised physical facts fixture']);
        $this->putJson('/api/v1/admin/catalog/properties/'.$property, $input)->assertOk();
        $this->assertSame(2, DB::table('property_listings')->where('status', 'pending_verification')->count());
        $event = DB::table('listing_status_history')->where('previous_status', 'published')->first();
        $this->assertTrue(Str::isUlid($event->public_id));
        $this->getJson('/api/v1/properties')->assertJsonCount(0, 'data');
    }

    public function test_price_changes_create_immutable_exact_minor_unit_history_and_reverification(): void
    {
        $property = $this->property();
        $id = $this->listing($property);
        $input = $this->listingInput($property, ['asking_price_minor' => 149999999]);
        $input['external_reference'] = DB::table('property_listings')->where('public_id', $id)->value('external_reference');
        $this->putJson('/api/v1/admin/catalog/listings/'.$id, $input)->assertOk();
        $this->assertDatabaseHas('listing_price_history', ['amount_minor' => 149999999]);
        $event = DB::table('audit_events')->where('action', 'catalog.listing_updated')->first();
        $this->assertSame(150000000, json_decode($event->previous_values, true)['asking_price_minor']);
        $this->assertSame(149999999, json_decode($event->new_values, true)['asking_price_minor']);
        $this->assertDatabaseHas('property_listings', ['public_id' => $id, 'status' => 'pending_verification']);
        $input['asking_price_minor'] = 12.345;
        $this->putJson('/api/v1/admin/catalog/listings/'.$id, $input)->assertUnprocessable();
        try {
            DB::transaction(fn () => DB::table('listing_price_history')->update(['amount_minor' => 1]));
            $this->fail('History was editable.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    public function test_public_search_and_filters_are_selective_and_do_not_expose_private_or_heavy_data(): void
    {
        $property = $this->property();
        $listing = $this->listing($property, ['title' => 'Distinctive fixture search', 'asking_price_minor' => 123456789]);
        $this->listing($property, ['title' => 'Unrelated fixture rental', 'transaction_type' => 'rent']);
        $result = $this->getJson('/api/v1/properties?q=Distinctive&transaction=sale&min_price=123456789&max_price=123456789&min_lot=100&max_floor=100&bedrooms=2&source='.$this->source.'&location='.$this->city)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $listing);
        foreach (['private_address', 'latitude', 'longitude', 'media', 'description', 'price_history', 'contact'] as $key) {
            $this->assertArrayNotHasKey($key, $result->json('data.0'));
        }
        $this->getJson('/api/v1/properties?max_price=200000000')->assertOk()->assertJsonCount(2, 'data');
        $slug = DB::table('properties')->where('public_id', $property)->value('slug');
        $detail = $this->getJson('/api/v1/properties/'.$slug)->assertOk();
        $this->assertStringNotContainsString('PRIVATE-FIXTURE-ADDRESS', $detail->getContent());
        $detail->assertJsonPath('data.contact', null)->assertJsonPath('data.coordinate_precision', 'approximate');

        $buyer = $this->person('buyer');
        $this->login($buyer, true);
        $this->getJson('/api/v1/properties?q=Distinctive')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $listing);
        $buyerDetail = $this->getJson('/api/v1/properties/'.$slug.'?listing='.$listing)->assertOk();
        $this->assertStringNotContainsString('PRIVATE-FIXTURE-ADDRESS', $buyerDetail->getContent());
        $this->getJson('/api/v1/admin/catalog/properties/'.$property)->assertForbidden();
    }

    public function test_blank_source_permission_is_not_public_in_feed_or_detail(): void
    {
        $property = $this->property();
        $listing = $this->listing($property);
        $slug = DB::table('properties')->where('public_id', $property)->value('slug');
        DB::table('property_sources')->where('public_id', $this->source)->update(['reuse_authorization' => ' ']);
        $this->getJson('/api/v1/properties')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/properties/'.$slug.'?listing='.$listing)->assertNotFound();
    }

    public function test_public_cursor_bounds_all_sort_orders_and_query_counts(): void
    {
        $property = $this->property();
        $internal = DB::table('properties')->where('public_id', $property)->value('id');
        $source = DB::table('property_sources')->where('public_id', $this->source)->value('id');
        $rows = [];
        for ($i = 0; $i < 60; $i++) {
            $rows[] = ['public_id' => strtolower((string) Str::ulid()), 'property_id' => $internal, 'source_id' => $source, 'external_reference' => 'pagination-fixture-'.$i, 'original_url' => 'https://example.com/fixture', 'title' => 'Pagination fixture '.$i, 'transaction_type' => 'sale', 'asking_price_minor' => $i === 0 ? null : 10000 + $i, 'status' => 'published', 'last_checked_at' => now(), 'published_at' => now(), 'verified_property_revision' => 1, 'created_by' => $this->owner->id];
        }DB::table('property_listings')->insert($rows);
        foreach (['newest', 'price_low', 'price_high'] as $sort) {
            $first = $this->getJson('/api/v1/properties?sort='.$sort)->assertOk()->assertJsonCount(24, 'data')->assertJsonPath('pagination.per_page', 24);
            $next = $first->json('pagination.next_cursor');
            $this->assertNotNull($next);
            $second = $this->getJson('/api/v1/properties?sort='.$sort.'&cursor='.urlencode($next))->assertOk()->assertJsonCount(24, 'data');
            $this->assertSame([], array_intersect(array_column($first->json('data'), 'id'), array_column($second->json('data'), 'id')));
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/properties?per_page=24')->assertOk();
        $small = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->getJson('/api/v1/properties?per_page=50')->assertOk()->assertJsonCount(50, 'data');
        $this->assertSame($small, count(DB::getQueryLog()));
        $this->assertLessThanOrEqual(3, $small);
        DB::disableQueryLog();
    }

    public function test_invalid_filters_and_admin_page_sizes_fail_closed(): void
    {
        foreach (['per_page=51', 'per_page=0', 'sort=password', 'transaction=sold', 'min_price=-1', 'min_price=100&max_price=99', 'q[]=invalid', 'location=wrong', 'auction_from=2026-12-10&auction_to=2026-12-01'] as $query) {
            $this->getJson('/api/v1/properties?'.$query)->assertUnprocessable();
        }
        foreach (['properties', 'listings', 'foreclosures', 'auctions', 'property-types', 'locations', 'listing-verification', 'reported-listings', 'listing-history'] as $resource) {
            $this->getJson('/api/v1/admin/catalog/'.$resource.'?per_page=25')->assertOk()->assertJsonPath('pagination.per_page', 25);
            $this->getJson('/api/v1/admin/catalog/'.$resource.'?per_page=24')->assertUnprocessable();
            $this->getJson('/api/v1/admin/catalog/'.$resource.'?sort=password')->assertUnprocessable();
        }
    }

    public function test_geospatial_queries_use_only_public_coordinates_and_require_bounded_viewports(): void
    {
        $property = $this->property();
        $this->listing($property);
        $all = $this->getJson('/api/v1/properties/map?west=123.8&east=124&south=10.2&north=10.5')->assertOk();
        $this->assertCount(1, $all->json('data.clusters'));
        $this->assertNotEqualsWithDelta(10.3157123, (float) $all->json('data.clusters.0.latitude'), 0.0001);
        $this->getJson('/api/v1/properties/map?west=123.8854&east=123.8855&south=10.3157&north=10.3158')->assertOk()->assertJsonCount(0, 'data.clusters');
        $this->getJson('/api/v1/properties/map')->assertUnprocessable();
        $this->getJson('/api/v1/properties/map?west=110&east=130&south=0&north=20')->assertUnprocessable();
        $this->postJson('/api/v1/admin/catalog/properties', $this->propertyInput(['coordinate_precision' => 'exact']))->assertUnprocessable();
        $unknown = $this->property(['coordinate_precision' => 'unknown']);
        $this->listing($unknown);
        $this->getJson('/api/v1/properties/map?west=123.8&east=124&south=10.2&north=10.5')->assertJsonCount(1, 'data.clusters');
    }

    public function test_auction_and_acquired_asset_validation_preserves_unknown_information(): void
    {
        $property = $this->property();
        $input = $this->listingInput($property, ['transaction_type' => 'auction']);
        $this->postJson('/api/v1/admin/catalog/listings', $input)->assertUnprocessable();
        $input['auction'] = ['institution' => 'Fixture institution', 'minimum_bid_minor' => 10000, 'appraised_value_minor' => 50000, 'schedules' => [['starts_at' => now()->addDay()->toIso8601String(), 'deadline_at' => now()->addDays(2)->toIso8601String(), 'status' => 'scheduled']]];
        $this->postJson('/api/v1/admin/catalog/listings', $input)->assertUnprocessable();
        $input['auction']['appraisal_source_url'] = 'https://example.com/appraisal';
        $id = $this->postJson('/api/v1/admin/catalog/listings', $input)->assertCreated()->json('data.id');
        $this->assertDatabaseHas('auctions', ['minimum_bid_minor' => 10000, 'appraised_value_minor' => 50000]);
        $input['external_reference'] = 'invalid-schedule-fixture';
        $input['auction']['schedules'][0]['deadline_at'] = now()->toIso8601String();
        $this->postJson('/api/v1/admin/catalog/listings', $input)->assertUnprocessable();
        $this->postJson('/api/v1/admin/catalog/listings', $this->listingInput($property, ['foreclosed' => true]))->assertUnprocessable();
        $this->listing($property, ['foreclosed' => true, 'asset' => ['institution' => 'Fixture bank', 'occupancy_status' => 'unknown']]);
        $this->assertDatabaseHas('acquired_asset_inventory', ['occupancy_status' => 'unknown', 'appraised_value_minor' => null]);
    }

    public function test_source_and_distressed_evidence_cannot_be_fabricated_by_missing_fields(): void
    {
        $property = $this->property();
        $this->postJson('/api/v1/admin/catalog/listings', $this->listingInput($property, ['distressed' => true]))->assertUnprocessable();
        $this->postJson('/api/v1/admin/catalog/listings', $this->listingInput($property, ['original_url' => 'https://unrelated.example.org/advertisement']))->assertUnprocessable();
    }

    public function test_verified_users_can_save_report_and_compare_without_cross_user_leaks(): void
    {
        $property = $this->property();
        $listing = $this->listing($property);
        $buyer = $this->person();
        $this->postJson('/api/v1/auth/logout');
        $this->login($buyer);
        $this->postJson('/api/v1/properties/'.$property.'/save', ['saved' => true])->assertOk();
        $this->postJson('/api/v1/properties/'.$property.'/save', ['saved' => true])->assertOk();
        $this->assertSame(1, DB::table('saved_property_references')->count());
        $this->getJson('/api/v1/properties/saved')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/properties/listings/'.$listing.'/report', ['category' => 'price', 'statement' => 'Explicit fixture report about price information.'])->assertCreated();
        $this->postJson('/api/v1/properties/listings/'.$listing.'/report', ['category' => 'price', 'statement' => 'Repeated fixture report should remain idempotent.'])->assertCreated();
        $this->assertSame(1, DB::table('listing_reports')->count());
        $this->getJson('/api/v1/properties/comparison?ids[]='.$property)->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/auth/logout');
        $this->login($this->person());
        $this->getJson('/api/v1/properties/saved')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/api/v1/properties/'.$property.'/save')->assertNotFound();
    }

    public function test_bulk_actions_are_bounded_idempotent_and_recheck_permissions(): void
    {
        $property = $this->property();
        $listing = $this->listing($property);
        $key = (string) Str::uuid();
        $input = ['listing_ids' => [$listing], 'status' => 'archived', 'reason' => 'Bulk archive explicit fixture', 'idempotency_key' => $key];
        $batch = $this->postJson('/api/v1/admin/catalog/batches', $input)->assertAccepted()->json('data.id');
        $this->postJson('/api/v1/admin/catalog/batches', $input)->assertAccepted()->assertJsonPath('data.id', $batch);
        $job = new TransitionListings($batch);
        $job->handle(app(ListingWriter::class));
        $job->handle(app(ListingWriter::class));
        $this->getJson('/api/v1/admin/catalog/batches/'.$batch)->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.processed_count', 1);
        $this->assertSame(1, DB::table('listing_status_history')->where('status', 'archived')->count());
        $input['status'] = 'draft';
        $this->postJson('/api/v1/admin/catalog/batches', $input)->assertStatus(409);
        $input['listing_ids'] = array_fill(0, 101, $listing);
        $input['idempotency_key'] = (string) Str::uuid();
        $this->postJson('/api/v1/admin/catalog/batches', $input)->assertUnprocessable();
        $another = $this->listing($property);
        $pending = app(BulkActions::class)->submit($this->owner, [$another], 'archived', 'Permission revocation fixture', (string) Str::uuid());
        DB::table('users')->where('id', $this->owner->id)->update(['status' => 'suspended']);
        (new TransitionListings($pending))->handle(app(ListingWriter::class));
        $this->assertDatabaseHas('catalog_bulk_batches', ['public_id' => $pending, 'status' => 'failed']);
        $this->assertDatabaseHas('property_listings', ['public_id' => $another, 'status' => 'published']);
    }

    public function test_expiration_is_bounded_idempotent_and_does_not_mark_sold(): void
    {
        $property = $this->property();
        $id = $this->listing($property);
        DB::table('property_listings')->where('public_id', $id)->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/v1/properties')->assertJsonCount(0, 'data');
        $job = new ExpireListings;
        $job->handle(app(SecurityAudit::class));
        $job->handle(app(SecurityAudit::class));
        $this->assertDatabaseHas('property_listings', ['public_id' => $id, 'status' => 'expired']);
        $this->assertSame(1, DB::table('listing_status_history')->where('status', 'expired')->count());
    }

    public function test_media_is_validated_queued_and_reencoded_before_publication(): void
    {
        Storage::fake('s3');
        $property = $this->property();
        $upload = $this->withHeader('Accept', 'application/json')->post('/api/v1/admin/catalog/properties/'.$property.'/media', ['image' => UploadedFile::fake()->image('fixture.png', 1000, 700), 'alt' => 'Explicit test image', 'reuse_authorization' => 'Isolated development fixture image only.', 'reason' => 'Upload isolated fixture image'])->assertAccepted();
        $media = $upload->json('data.id');
        Queue::assertPushed(ProcessPropertyMedia::class);
        (new ProcessPropertyMedia($media))->handle();
        $this->get('/api/v1/properties/media/'.$media.'/thumb')->assertNotFound();
        $this->listing($property);
        $response = $this->get('/api/v1/properties/media/'.$media.'/thumb')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $size = getimagesizefromstring($response->getContent());
        $this->assertLessThanOrEqual(640, max($size[0], $size[1]));
        $this->post('/api/v1/admin/catalog/properties/'.$property.'/media', ['image' => UploadedFile::fake()->create('bad.svg', 10, 'image/svg+xml'), 'alt' => 'Invalid image fixture', 'reuse_authorization' => 'Isolated fixture only.', 'reason' => 'Reject unsafe fixture image'])->assertUnprocessable();
    }
}
