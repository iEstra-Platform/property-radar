<?php

namespace Tests\Feature;

use App\Modules\Billing\Application\ConfigureBilling;
use App\Modules\Billing\Application\RegenerateDemoSubscriptions;
use App\Modules\Billing\Application\RetireDemoSubscriptions;
use App\Modules\Catalog\Application\CorrectLegacyDemoCatalog;
use App\Modules\Catalog\Application\RetireDemoListings;
use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Demo\Application\DemoPurge;
use App\Modules\Demo\Application\DemoReset;
use App\Modules\Demo\Application\DemoSeeder;
use App\Modules\Demo\Application\DemoTargetGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\InteractsWithIdentity;
use Tests\TestCase;

final class DemoSeederTest extends TestCase
{
    use InteractsWithIdentity, RefreshDatabase;

    private const PASSWORD = 'Isolated-fixture-password-123!';

    private function useIsolatedTestGuard(): void
    {
        $this->assertSame('propertyradar_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertTrue(app()->environment('testing'));
        $this->app->instance(DemoGuard::class, new class implements DemoGuard
        {
            public function assertSafe(): void
            {
                if (! app()->environment('testing') || DB::selectOne('SELECT current_database() AS name')->name !== 'propertyradar_test') {
                    throw new RuntimeException('Test fixture requires the isolated test database.');
                }
            }
        });
    }

    public function test_free_subscription_retirement_preserves_referenced_accounts_and_history(): void
    {
        $this->useIsolatedTestGuard();
        app(ConfigureBilling::class)->handle();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->artisan('iestra:demo:billing')->assertSuccessful();
            $admin = $this->person('finance-administrator');
            $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
            $account = DB::table('billing_accounts')->orderBy('id')->firstOrFail();
            $feature = DB::table('billing_features')->value('id');
            DB::table('billing_usage')->insert(['billing_account_id' => $account->id, 'feature_id' => $feature, 'period_key' => '2026-12', 'used' => 1]);
            $action = app(RetireDemoSubscriptions::class);
            $preview = $action->run($admin, true);
            $this->assertSame(9, $preview['eligible']);
            $this->assertSame(1, $preview['blocked']);
            $this->assertSame(10, DB::table('billing_subscriptions')->where('status', 'active')->count());
            $this->assertSame(9, $action->run($admin, false)['eligible']);
            $this->assertDatabaseHas('billing_usage', ['billing_account_id' => $account->id, 'used' => 1]);
            $this->assertDatabaseHas('billing_subscriptions', ['billing_account_id' => $account->id, 'status' => 'active']);
            $this->assertSame(19, DB::table('billing_subscription_history')->count());
            $this->assertSame(10, DB::table('billing_accounts')->count());
            $repeat = $action->run($admin, false);
            $this->assertSame(0, $repeat['eligible']);
            $this->assertSame(9, $repeat['retired']);
            $this->assertSame(1, $repeat['blocked']);
            $this->assertSame(0, DB::table('billing_transactions')->count());
            $regenerate = app(RegenerateDemoSubscriptions::class);
            $this->assertSame(9, $regenerate->run($admin)['created']);
            $this->assertSame(10, DB::table('billing_accounts')->count());
            $this->assertSame(10, DB::table('billing_subscriptions')->where('status', 'active')->count());
            $this->assertSame(9, DB::table('billing_subscriptions')->where('status', 'cancelled')->count());
            $this->assertSame(28, DB::table('billing_subscription_history')->count());
            $this->assertSame(0, $regenerate->run($admin)['created']);
            $this->assertDatabaseHas('billing_usage', ['billing_account_id' => $account->id, 'used' => 1]);
            $this->assertSame(0, DB::table('billing_transactions')->count());
            $this->assertSame(9, $action->run($admin, false)['eligible']);
            $this->assertSame(9, $regenerate->run($admin)['created']);
            $this->assertSame(10, DB::table('billing_subscriptions')->where('status', 'active')->count());
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_listing_retirement_preserves_genuine_references_and_immutable_history(): void
    {
        $this->useIsolatedTestGuard();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->artisan('iestra:demo:catalog')->assertSuccessful();
            $admin = $this->person('platform-administrator');
            $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
            $manual = $this->person();
            $listing = DB::table('property_listings')->orderBy('id')->firstOrFail();
            DB::table('listing_reports')->insert(['listing_id' => $listing->id, 'reporter_id' => $manual->id, 'category' => 'other', 'statement' => 'A genuine user report.']);
            $action = app(RetireDemoListings::class);
            $preview = $action->run($admin, true);
            $this->assertSame(11, $preview['eligible']);
            $this->assertSame(1, $preview['blocked']);
            $this->assertSame(12, DB::table('property_listings')->where('status', 'published')->count());
            $historyCount = DB::table('listing_status_history')->count();
            $result = $action->run($admin, false);
            $this->assertSame(11, $result['eligible']);
            $this->assertSame(1, $result['blocked']);
            $this->assertDatabaseHas('property_listings', ['id' => $listing->id, 'status' => 'published']);
            $this->assertDatabaseHas('listing_reports', ['listing_id' => $listing->id, 'reporter_id' => $manual->id]);
            $this->assertSame($historyCount + 11, DB::table('listing_status_history')->count());
            $this->assertSame(12, DB::table('listing_price_history')->count());
            $repeat = $action->run($admin, false);
            $this->assertSame(0, $repeat['eligible']);
            $this->assertSame(11, $repeat['already_archived']);
            $this->assertSame(1, $repeat['blocked']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_legacy_catalog_correction_appends_history_and_preserves_edited_fixtures(): void
    {
        $this->useIsolatedTestGuard();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->artisan('iestra:demo:catalog')->assertSuccessful();
            $admin = $this->person('platform-administrator');
            $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
            $tag = substr($batch['id'], -10);
            $property = DB::table('properties')->where('canonical_reference', 'demo-'.$tag.'-property-1')->firstOrFail();
            $listing = DB::table('property_listings')->where('property_id', $property->id)->firstOrFail();
            // Recreate the original generator's facts without altering its initial timestamps.
            DB::table('properties')->where('id', $property->id)->update(['floor_area' => 58, 'bedrooms' => 1, 'bathrooms' => 2]);
            $edited = DB::table('properties')->where('canonical_reference', 'demo-'.$tag.'-property-8')->firstOrFail();
            DB::table('properties')->where('id', $edited->id)->update(['title' => 'Manually edited demo', 'updated_at' => now()->addSecond()]);
            $action = app(CorrectLegacyDemoCatalog::class);
            $this->assertSame(1, $action->run($admin, true)['corrected']);
            $this->assertDatabaseHas('properties', ['id' => $property->id, 'bedrooms' => 1]);
            $this->assertSame(1, $action->run($admin, false)['corrected']);
            $this->assertDatabaseHas('properties', ['id' => $property->id, 'floor_area' => null, 'bedrooms' => null, 'bathrooms' => null, 'revision' => 2]);
            $this->assertDatabaseHas('properties', ['id' => $edited->id, 'title' => 'Manually edited demo']);
            $this->assertDatabaseHas('property_listings', ['id' => $listing->id, 'status' => 'published', 'verified_property_revision' => 2]);
            $this->assertSame(3, DB::table('listing_status_history')->where('listing_id', $listing->id)->count());
            $this->assertSame(2, DB::table('listing_verifications')->where('listing_id', $listing->id)->count());
            $this->assertSame(1, DB::table('listing_price_history')->where('listing_id', $listing->id)->count());
            $this->assertSame(1, DB::table('audit_events')->where('action', 'demo.catalog_fixture_corrected')->count());
            $this->assertSame(0, $action->run($admin, false)['corrected']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_real_guard_refuses_the_test_database_even_when_enabled(): void
    {
        config(['demo.enabled' => true]);
        $this->expectException(RuntimeException::class);
        app(DemoTargetGuard::class)->assertSafe();
    }

    public function test_guarded_catalog_is_repeatable_public_and_blocks_unsafe_cleanup(): void
    {
        $this->useIsolatedTestGuard();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->artisan('iestra:demo:catalog')->assertSuccessful();
            $first = DB::table('demo_seed_records')->where('batch_id', $batch['id'])->count();
            $development = DB::table('condo_developments')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'condo_developments')->select('record_id'))->value('id');
            DB::table('condo_development_summaries')->where('development_id', $development)->update(['min_verified_price_minor' => 1]);
            $this->artisan('iestra:demo:catalog')->assertSuccessful();
            $this->assertNotSame(1, (int) DB::table('condo_development_summaries')->where('development_id', $development)->value('min_verified_price_minor'));
            $this->assertSame(1, DB::table('audit_events')->where('action', 'demo.catalog_seeded')->count());
            $this->assertSame($first, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->count());
            $this->assertSame(12, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'properties')->count());
            $this->assertSame(10, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'condo_developments')->count());
            $demoListings = DB::table('property_listings')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'property_listings')->select('record_id'));
            $this->assertGreaterThan(0, (clone $demoListings)->where('transaction_type', 'rent')->count());
            $this->assertSame(0, (clone $demoListings)->where('transaction_type', 'rent')->where(fn ($query) => $query->whereNull('rental_period')->orWhere('rental_period', '<>', 'month'))->count());
            $this->assertSame(0, (clone $demoListings)->where('transaction_type', '<>', 'rent')->whereNotNull('rental_period')->count());
            $this->assertSame(0, (clone $demoListings)->where('transaction_type', 'rent')->where('asking_price_minor', '>', 10000000)->count());
            $this->assertGreaterThan(0, (clone $demoListings)->whereNull('asking_price_minor')->count());
            $this->assertSame(0, DB::table('properties as p')->join('property_types as t', 't.id', '=', 'p.property_type_id')->where('t.category', '<>', 'residential')->whereNotNull('p.bedrooms')->count());
            $this->assertSame(0, DB::table('properties as p')->join('property_types as t', 't.id', '=', 'p.property_type_id')->where('t.category', '<>', 'residential')->whereNotNull('p.bathrooms')->count());
            $this->assertSame(0, DB::table('properties as p')->join('property_types as t', 't.id', '=', 'p.property_type_id')->where('t.category', 'land')->whereNotNull('p.floor_area')->count());
            $this->getJson('/api/v1/properties?market=cebu&per_page=6')->assertOk()->assertJsonCount(6, 'data');
            $this->getJson('/api/v1/condos?market=cebu&per_page=6')->assertOk()->assertJsonCount(6, 'data');
            $preview = app(DemoPurge::class)->run(true);
            $this->assertGreaterThan(0, $preview['blocked']);
            $this->assertGreaterThan(0, $preview['eligible']);
            $this->assertGreaterThan(0, app(DemoPurge::class)->run(false)['blocked']);
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $batch['id'], 'status' => 'partial']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_free_billing_fixtures_are_personal_repeatable_and_do_not_create_payments(): void
    {
        $this->useIsolatedTestGuard();
        app(ConfigureBilling::class)->handle();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->artisan('iestra:demo:billing')->assertSuccessful();
            $this->artisan('iestra:demo:billing')->assertSuccessful();
            $this->assertSame(1, DB::table('audit_events')->where('action', 'demo.billing_seeded')->count());
            $this->assertSame(10, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'billing_subscriptions')->count());
            $this->assertSame(10, DB::table('billing_accounts')->where('kind', 'personal')->whereNotNull('owner_user_id')->count());
            $this->assertSame(0, DB::table('billing_transactions')->count());
            $this->assertGreaterThan(0, app(DemoPurge::class)->run(true)['blocked']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_billing_fixture_refuses_existing_account_without_overwriting_it(): void
    {
        $this->useIsolatedTestGuard();
        app(ConfigureBilling::class)->handle();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $user = DB::table('users')->where('email', 'admin@demo.example.test')->value('id');
            DB::table('billing_accounts')->insert(['owner_user_id' => $user, 'kind' => 'personal', 'currency' => 'PHP', 'name' => 'Existing account']);
            $this->artisan('iestra:demo:billing')->assertFailed();
            $this->assertDatabaseHas('billing_accounts', ['owner_user_id' => $user, 'name' => 'Existing account']);
            $this->assertSame(0, DB::table('demo_seed_records')->where('resource', 'billing_subscriptions')->count());
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_guard_refuses_disabled_or_nonlocal_configuration(): void
    {
        foreach (['production', 'local'] as $environment) {
            $original = $this->app['env'];
            try {
                $this->app['env'] = $environment;
                config(['demo.enabled' => $environment === 'production']);
                try {
                    app(DemoTargetGuard::class)->assertSafe();
                    $this->fail('Unsafe demo target was accepted.');
                } catch (RuntimeException $error) {
                    $this->assertStringContainsString('Demo operations require', $error->getMessage());
                }
            } finally {
                $this->app['env'] = $original;
            }
        }
    }

    public function test_tracked_identities_are_idempotent_and_selective_cleanup_preserves_other_data(): void
    {
        // This test-only guard is never registered in application bootstrapping.
        $this->useIsolatedTestGuard();
        $manualOwner = $this->person('platform-owner');
        $manualUser = $this->person();
        $seed = app(DemoSeeder::class);
        $batch = $seed->seed('small', 12345);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->assertSame(15, $batch['count']);
            $this->assertFileExists($path);
            $this->assertTrue($seed->seed('small', 12345)['reused']);
            $this->assertSame(15, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'users')->count());
            $demo = DB::table('users')->where('email', 'buyer@demo.example.test')->first();
            DB::table('sessions')->insert(['id' => 'demo-test-session', 'user_id' => $demo->id, 'payload' => '', 'last_activity' => time()]);
            $preview = app(DemoPurge::class)->run(true);
            $this->assertSame(14, $preview['eligible']);
            $this->assertSame(1, $preview['blocked']);
            $this->assertDatabaseHas('users', ['id' => $demo->id]);
            $result = app(DemoPurge::class)->run(false);
            $this->assertSame(1, $result['blocked']);
            $this->assertDatabaseHas('users', ['id' => $demo->id]);
            $this->assertDatabaseHas('users', ['id' => $manualOwner->id]);
            $this->assertDatabaseHas('users', ['id' => $manualUser->id]);
            $this->assertSame(14, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->whereNotNull('removed_at')->count());
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_standard_batch_omits_sole_demo_owner_and_can_be_fully_removed(): void
    {
        $this->useIsolatedTestGuard();
        $manual = $this->person();
        $batch = app(DemoSeeder::class)->seed('standard', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->assertSame(100, $batch['count']);
            $this->assertDatabaseMissing('users', ['email' => 'owner@demo.example.test']);
            $this->assertSame(100, app(DemoPurge::class)->run(true)['eligible']);
            $this->assertSame(0, app(DemoPurge::class)->run(false)['blocked']);
            $this->assertFileDoesNotExist($path);
            $this->assertDatabaseHas('users', ['id' => $manual->id]);
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $batch['id'], 'status' => 'purged']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_existing_matching_email_causes_atomic_failure_without_overwrite(): void
    {
        $this->useIsolatedTestGuard();
        $manual = $this->person('buyer', ['email' => 'buyer@demo.example.test']);
        try {
            app(DemoSeeder::class)->seed('small', 42);
            $this->fail('A conflicting account was accepted.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('already exists', $error->getMessage());
        }
        $this->assertDatabaseHas('users', ['id' => $manual->id, 'email' => 'buyer@demo.example.test']);
        $this->assertSame(1, DB::table('demo_seed_batches')->where('status', 'failed')->count());
        $this->assertSame(0, DB::table('demo_seed_records')->count());
    }

    public function test_concurrent_seed_is_refused(): void
    {
        $this->useIsolatedTestGuard();
        config(['database.connections.demo_lock_test' => config('database.connections.pgsql')]);
        $other = DB::connection('demo_lock_test');
        $this->assertTrue((bool) $other->selectOne('SELECT pg_try_advisory_lock(73120) AS locked')->locked);
        try {
            try {
                app(DemoSeeder::class)->seed('small', 42);
                $this->fail('Concurrent seed was accepted.');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('Another demo operation', $error->getMessage());
            }
        } finally {
            $other->select('SELECT pg_advisory_unlock(73120)');
            DB::purge('demo_lock_test');
        }
    }

    public function test_reset_recreates_only_eligible_demo_identities_and_preserves_manual_records(): void
    {
        $this->useIsolatedTestGuard();
        $manual = $this->person();
        $before = app(DemoSeeder::class)->seed('small', 42);
        $beforePath = storage_path('app/private/iestra-demo-'.$before['id'].'.json');
        $after = null;
        try {
            $after = app(DemoReset::class)->run('small', 42);
            $this->assertNotSame($before['id'], $after['id']);
            $this->assertSame(15, $after['count']);
            $this->assertSame(12, DB::table('demo_seed_records')->where('batch_id', $after['id'])->where('resource', 'like', 'geography_%')->where('created_by_batch', false)->count());
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $before['id'], 'status' => 'purged']);
            $this->assertDatabaseHas('users', ['id' => $manual->id]);
            $this->assertFileDoesNotExist($beforePath);
        } finally {
            foreach ([$before['id'], $after['id'] ?? null] as $id) {
                if ($id && is_file($path = storage_path('app/private/iestra-demo-'.$id.'.json'))) {
                    unlink($path);
                }
            }
        }
    }

    public function test_reset_refuses_a_batch_with_protected_references(): void
    {
        $this->useIsolatedTestGuard();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $id = DB::table('users')->where('email', 'buyer@demo.example.test')->value('id');
            DB::table('sessions')->insert(['id' => 'blocked-demo-reset', 'user_id' => $id, 'payload' => '', 'last_activity' => time()]);
            try {
                app(DemoReset::class)->run('small', 42);
                $this->fail('Reset accepted a referenced fixture.');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('cannot be safely removed', $error->getMessage());
            }
            $this->assertSame(15, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'users')->whereNull('removed_at')->count());
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $batch['id'], 'status' => 'completed']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_reset_on_empty_target_starts_a_guarded_batch(): void
    {
        $this->useIsolatedTestGuard();
        $batch = app(DemoReset::class)->run('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->assertSame(15, $batch['count']);
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $batch['id'], 'status' => 'completed']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_geography_is_tracked_idempotently_and_preserved_during_cleanup(): void
    {
        $this->useIsolatedTestGuard();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $region = DB::table('geography_regions')->where('name', 'Central Visayas')->first();
            $province = DB::table('geography_provinces')->where('region_id', $region->id)->where('name', 'Cebu')->first();
            $this->assertDatabaseHas('geography_cities', ['region_id' => $region->id, 'name' => 'Cebu City', 'province_id' => null]);
            $this->assertDatabaseHas('geography_cities', ['region_id' => $region->id, 'name' => 'Liloan', 'province_id' => $province->id]);
            $this->assertSame(12, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'like', 'geography_%')->count());
            app(DemoSeeder::class)->seed('small', 42);
            $this->assertSame(10, DB::table('geography_cities')->count());
            app(DemoPurge::class)->run(false);
            $this->assertSame(10, DB::table('geography_cities')->count());
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $batch['id'], 'status' => 'purged']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_conflicting_geography_rolls_back_without_changing_existing_places(): void
    {
        $this->useIsolatedTestGuard();
        $region = DB::table('geography_regions')->insertGetId(['name' => 'Central Visayas']);
        $province = DB::table('geography_provinces')->insertGetId(['region_id' => $region, 'name' => 'Cebu']);
        $city = DB::table('geography_cities')->insertGetId(['region_id' => $region, 'province_id' => $province, 'name' => 'Cebu City']);
        try {
            app(DemoSeeder::class)->seed('small', 42);
            $this->fail('Conflicting geography was accepted.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('different hierarchy', $error->getMessage());
        }
        $this->assertDatabaseHas('geography_cities', ['id' => $city, 'province_id' => $province]);
        $this->assertSame(0, DB::table('demo_seed_records')->count());
        $this->assertSame(0, DB::table('users')->where('email', 'buyer@demo.example.test')->count());
    }
}
