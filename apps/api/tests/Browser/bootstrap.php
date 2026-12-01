<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Explicit development fixtures. This script cannot run against the normal application database.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local') || config('database.connections.pgsql.database') !== 'propertyradar_browser_test') {
    throw new LogicException('Browser fixtures require the isolated local browser-test database.');
}
Artisan::call('billing:configure');
DB::transaction(function () {
    $hash = Hash::make('Browser-fixture-password-123!');
    $rows = [];
    $people = [['owner', 'Browser owner fixture'], ['admin', 'Browser administrator fixture'], ['buyer', 'Browser buyer fixture'], ['finance', 'Browser finance fixture'], ['partner', 'Browser partner fixture']];
    for ($i = 1; $i <= 30; $i++) {
        $people[] = ['pagination'.$i, 'Browser pagination fixture '.$i];
    }
    foreach ($people as [$key,$name]) {
        $rows[] = ['public_id' => strtolower((string) Str::ulid()), 'name' => $name, 'email' => $key.'@browser.example.test', 'password' => $hash, 'status' => 'active', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('users')->upsert($rows, ['email'], ['name', 'password', 'status', 'email_verified_at', 'updated_at']);
    $users = DB::table('users')->whereIn('email', array_column($rows, 'email'))->get(['id', 'email']);
    DB::table('users')->whereIn('id', $users->pluck('id'))->update(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'auth_version' => DB::raw('auth_version+1')]);
    $roles = DB::table('roles')->whereIn('key', ['platform-owner', 'platform-administrator', 'finance-administrator', 'buyer'])->pluck('id', 'key');
    $links = $users->map(fn ($user) => ['user_id' => $user->id, 'role_id' => $roles[match ($user->email) { 'owner@browser.example.test' => 'platform-owner', 'admin@browser.example.test' => 'platform-administrator', 'finance@browser.example.test' => 'finance-administrator', default => 'buyer' }]])->all();
    DB::table('user_roles')->whereIn('user_id', $users->pluck('id'))->delete();
    DB::table('user_roles')->insert($links);
    DB::table('account_sessions')->whereIn('user_id', $users->pluck('id'))->update(['revoked_at' => now()]);

    // Explicit fake inventory exists only in this guarded browser database.
    $owner = $users->firstWhere('email', 'owner@browser.example.test');
    $type = DB::table('property_types')->where('key', 'house-and-lot')->value('id');
    $regionId = DB::table('geography_regions')->where('name', 'Browser fixture region')->value('id')
        ?? DB::table('geography_regions')->insertGetId(['name' => 'Browser fixture region']);
    // A geography shortcut fixture; this isolated record is not production geography.
    $provinceId = DB::table('geography_provinces')->where('name', 'Cebu')->where('region_id', $regionId)->value('id')
        ?? DB::table('geography_provinces')->insertGetId(['region_id' => $regionId, 'name' => 'Cebu']);
    if (! DB::table('geography_cities')->where('name', 'Liloan')->where('province_id', $provinceId)->exists()) {
        DB::table('geography_cities')->insert(['region_id' => $regionId, 'province_id' => $provinceId, 'name' => 'Liloan']);
    }
    $cityId = DB::table('geography_cities')->where('name', 'Browser fixture city')->value('id')
        ?? DB::table('geography_cities')->insertGetId(['region_id' => $regionId, 'name' => 'Browser fixture city']);
    $alternateProvinceId = DB::table('geography_provinces')->where('name', 'Browser alternate fixture province')->where('region_id', $regionId)->value('id')
        ?? DB::table('geography_provinces')->insertGetId(['region_id' => $regionId, 'name' => 'Browser alternate fixture province']);
    if (! DB::table('geography_cities')->where('name', 'Browser fixture city')->where('province_id', $alternateProvinceId)->exists()) {
        DB::table('geography_cities')->insert(['region_id' => $regionId, 'province_id' => $alternateProvinceId, 'name' => 'Browser fixture city']);
    }
    $sourceId = DB::table('property_sources')->where('name', 'Browser fixture source')->value('id')
        ?? DB::table('property_sources')->insertGetId(['name' => 'Browser fixture source', 'website_url' => 'https://example.com', 'reuse_authorization' => 'Test-only browser fixture; no real listing data.']);
    $propertyId = DB::table('properties')->where('canonical_reference', 'browser-fixture-property')->value('id');
    if ($propertyId === null) {
        $propertyId = DB::table('properties')->insertGetId([
            'canonical_reference' => 'browser-fixture-property', 'slug' => 'browser-fixture-property', 'title' => 'Browser fixture property',
            'property_type_id' => $type, 'lot_area' => 120, 'floor_area' => 80, 'bedrooms' => 2, 'bathrooms' => 1, 'created_by' => $owner->id,
        ]);
    }
    if (! DB::table('property_locations')->where('property_id', $propertyId)->exists()) {
        DB::table('property_locations')->insert([
            'property_id' => $propertyId, 'region_id' => $regionId, 'city_id' => $cityId, 'coordinate_precision' => 'approximate',
            'coordinate_confidence' => 0.8,
            'private_point' => DB::raw('ST_SetSRID(ST_MakePoint(123.8854,10.3157),4326)::geography'),
            'public_point' => DB::raw('ST_SnapToGrid(ST_SetSRID(ST_MakePoint(123.8854,10.3157),4326),0.02)'),
        ]);
    }
    $listingId = DB::table('property_listings')->where('external_reference', 'browser-fixture-advertisement')->value('id');
    if ($listingId === null) {
        $listingId = DB::table('property_listings')->insertGetId([
            'property_id' => $propertyId, 'source_id' => $sourceId, 'external_reference' => 'browser-fixture-advertisement',
            'original_url' => 'https://example.com/browser-fixture', 'title' => 'Browser fixture listing',
            'transaction_type' => 'sale', 'status' => 'published', 'asking_price_minor' => 150000000, 'resale' => true,
            'last_checked_at' => now(), 'published_at' => now(), 'created_by' => $owner->id, 'verified_property_revision' => 1,
        ]);
    }
    if (! DB::table('listing_verifications')->where('listing_id', $listingId)->exists()) {
        DB::table('listing_verifications')->insert([
            'listing_id' => $listingId, 'status' => 'verified', 'evidence_url' => 'https://example.com/browser-fixture',
            'reason' => 'Test-only browser fixture verification.', 'reviewer_id' => $owner->id, 'property_revision' => 1, 'checked_at' => now(),
        ]);
    }
    if (! DB::table('listing_price_history')->where('listing_id', $listingId)->exists()) {
        DB::table('listing_price_history')->insert([
            'listing_id' => $listingId, 'amount_minor' => 150000000, 'reason' => 'Test-only browser fixture price.', 'actor_id' => $owner->id,
        ]);
    }
    if (! DB::table('listing_status_history')->where('listing_id', $listingId)->exists()) {
        DB::table('listing_status_history')->insert([
            'listing_id' => $listingId, 'previous_status' => null, 'status' => 'published',
            'reason' => 'Test-only browser fixture publication.', 'actor_id' => $owner->id,
        ]);
    }
    // Cebu inventory is isolated test data, never loaded into the local application database.
    $cebuCityId = DB::table('geography_cities')->where('name', 'Liloan')->where('province_id', $provinceId)->value('id');
    $cebuProperty = DB::table('properties')->where('canonical_reference', 'browser-cebu-fixture')->value('id');
    if (! $cebuProperty) {
        $cebuProperty = DB::table('properties')->insertGetId(['canonical_reference' => 'browser-cebu-fixture', 'slug' => 'browser-cebu-fixture', 'title' => 'Browser Cebu fixture property', 'property_type_id' => $type, 'lot_area' => 120, 'bedrooms' => 2, 'created_by' => $owner->id]);
        DB::table('property_locations')->insert(['property_id' => $cebuProperty, 'region_id' => $regionId, 'province_id' => $provinceId, 'city_id' => $cebuCityId, 'coordinate_precision' => 'unknown']);
        DB::table('property_listings')->insert(['property_id' => $cebuProperty, 'source_id' => $sourceId, 'external_reference' => 'browser-cebu-fixture', 'original_url' => 'https://example.com/browser-cebu-fixture', 'title' => 'Browser Cebu fixture listing', 'transaction_type' => 'rent', 'status' => 'published', 'asking_price_minor' => null, 'last_checked_at' => now(), 'published_at' => now(), 'created_by' => $owner->id, 'verified_property_revision' => 1]);
    }
    $condoSource = DB::table('condo_sources')->where('name', 'Browser fixture condo source')->value('id')
        ?? DB::table('condo_sources')->insertGetId(['name' => 'Browser fixture condo source', 'url' => 'https://example.com', 'source_type' => 'developer', 'reuse_authorization' => 'Isolated browser test fixture', 'active' => true]);
    $developer = DB::table('condo_developers')->where('slug', 'browser-fixture-developer')->value('id')
        ?? DB::table('condo_developers')->insertGetId(['name' => 'Browser fixture developer', 'slug' => 'browser-fixture-developer', 'status' => 'active']);
    if (! DB::table('condo_developments')->where('slug', 'browser-cebu-development')->exists()) {
        DB::table('condo_developments')->insert(['developer_id' => $developer, 'status_source_id' => $condoSource, 'city_id' => $cebuCityId, 'name' => 'Browser Cebu fixture development', 'slug' => 'browser-cebu-development', 'status' => 'pre_selling', 'is_published' => true, 'last_verified_at' => null]);
    }

});
echo "Isolated browser fixtures initialized.\n";
