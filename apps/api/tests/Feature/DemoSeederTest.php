<?php

namespace Tests\Feature;

use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Demo\Application\DemoPurge;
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

    public function test_real_guard_refuses_the_test_database_even_when_enabled(): void
    {
        config(['demo.enabled' => true]);
        $this->expectException(RuntimeException::class);
        app(DemoTargetGuard::class)->assertSafe();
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
            $this->assertSame(15, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->count());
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
}
