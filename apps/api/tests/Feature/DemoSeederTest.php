<?php

namespace Tests\Feature;

use App\Modules\Billing\Application\ConfigureBilling;
use App\Modules\Billing\Application\DemoPayment;
use App\Modules\Billing\Application\RegenerateDemoSubscriptions;
use App\Modules\Billing\Application\RetireDemoPaidSubscriptions;
use App\Modules\Billing\Application\RetireDemoSubscriptions;
use App\Modules\Billing\Infrastructure\BillingEntitlements;
use App\Modules\Billing\Infrastructure\LocalDemoGateway;
use App\Modules\Catalog\Application\CatalogConfiguration;
use App\Modules\Catalog\Application\CorrectLegacyDemoCatalog;
use App\Modules\Catalog\Application\RetireDemoListings;
use App\Modules\CondoRadar\Application\RetireDemoDevelopments;
use App\Modules\Demo\Application\DemoBatchRetirementException;
use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Demo\Application\DemoOperationJournal;
use App\Modules\Demo\Application\DemoPurge;
use App\Modules\Demo\Application\DemoReset;
use App\Modules\Demo\Application\DemoSeeder;
use App\Modules\Demo\Application\DemoTargetGuard;
use App\Modules\Demo\Application\ResetDemoBatch;
use App\Modules\Demo\Application\RetireDemoBatch;
use App\Modules\Identity\Infrastructure\User;
use App\Modules\Reporting\Application\ReportingQuery;
use Database\Seeders\Demo\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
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

    public function test_demo_payment_is_guarded_account_owned_and_posts_balanced_ledger_once(): void
    {
        $this->useIsolatedTestGuard();
        config(['demo.payment_enabled' => true, 'billing.environment' => 'test']);
        app(ConfigureBilling::class)->handle();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->artisan('iestra:demo:catalog')->assertSuccessful();
            $this->artisan('iestra:demo:billing')->assertSuccessful();
            $finance = $this->person('finance-administrator');
            $finance->forceFill(['two_factor_confirmed_at' => now()])->save();
            app(RetireDemoSubscriptions::class)->run($finance, false);
            $account = DB::table('billing_accounts as a')->join('users as u', 'u.id', '=', 'a.owner_user_id')->where('u.email', 'buyer@demo.example.test')->firstOrFail(['a.*']);
            $user = User::findOrFail($account->owner_user_id);
            $other = $this->person();
            $price = DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('p.code', 'investor-pro')->where('v.interval', 'month')->value('v.public_id');
            $payment = app(DemoPayment::class);
            $credentials = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            $this->withCredentials()->withHeader('Origin', 'http://localhost:8080');
            $this->remember($this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $credentials[$user->email]]))->assertOk();
            $this->getJson('/api/v1/billing/demo/availability')->assertOk()->assertJsonPath('data.available', true);
            $checkout = $this->postJson('/api/v1/billing/demo/checkout', ['price_id' => $price])->assertCreated()->json('data');
            try {
                $payment->outcome($other, $checkout['attempt'], 'success');
                $this->fail('Another account cannot complete this checkout.');
            } catch (HttpException $exception) {
                $this->assertSame(404, $exception->getStatusCode());
            }
            $this->postJson('/api/v1/billing/demo/checkout/'.$checkout['attempt'], ['outcome' => 'pending'])->assertOk()->assertJsonPath('data.status', 'pending');
            $this->getJson('/api/v1/billing/demo/availability')->assertOk()->assertJsonPath('data.pending_checkout.attempt', $checkout['attempt']);
            $this->assertSame('pending', $payment->outcome($user, $checkout['attempt'], 'pending')['status']);
            $attempt = DB::table('billing_payment_attempts')->where('idempotency_key', $checkout['attempt'])->firstOrFail();
            $invoice = DB::table('billing_invoices')->where('id', $attempt->invoice_id)->firstOrFail();
            $gateway = app(LocalDemoGateway::class);
            $event = ['key' => $checkout['attempt'], 'attempt' => $attempt->public_id, 'invoice' => $invoice->public_id, 'account' => $user->public_id, 'amount' => (int) $invoice->total_minor, 'currency' => $invoice->currency, 'outcome' => 'success'];
            $payload = json_encode($event, JSON_THROW_ON_ERROR);
            try {
                $payment->processEvent($user, $payload, 'invalid');
                $this->fail('Unsigned events must fail.');
            } catch (RuntimeException $exception) {
                $this->assertSame('demo_event_signature_invalid', $exception->getMessage());
            }
            foreach (['amount' => $event['amount'] + 1, 'currency' => 'USD', 'account' => $other->public_id, 'invoice' => 'invalid', 'attempt' => 'invalid'] as $field => $value) {
                $bad = json_encode(array_replace($event, [$field => $value]), JSON_THROW_ON_ERROR);
                try {
                    $payment->processEvent($user, $bad, $gateway->sign($bad));
                    $this->fail('Mismatched event binding must fail.');
                } catch (RuntimeException $exception) {
                    $this->assertSame('demo_event_binding_mismatch', $exception->getMessage());
                }
            }
            DB::table('billing_payment_attempts')->insert(['invoice_id' => $invoice->id, 'provider' => 'local_demo', 'idempotency_key' => 'losing-attempt', 'status' => 'expired']);
            DB::table('billing_invoices')->where('id', $invoice->id)->update(['status' => 'void']);
            try {
                $payment->processEvent($user, $payload, $gateway->sign($payload));
                $this->fail('A temporarily unavailable invoice must not activate.');
            } catch (RuntimeException $exception) {
                $this->assertSame('invoice_not_open', $exception->getMessage());
            }
            $eventId = DB::table('billing_webhook_events')->where('provider_event_id', 'demo_'.hash('sha256', $payload))->value('id');
            $this->assertDatabaseHas('billing_webhook_events', ['id' => $eventId, 'status' => 'queued', 'failure_code' => 'processing_error']);
            DB::table('billing_invoices')->where('id', $invoice->id)->update(['status' => 'open']);
            $this->artisan('iestra:demo:retry-payment', ['event' => (string) $eventId])->assertSuccessful();
            $this->assertDatabaseHas('billing_webhook_events', ['id' => $eventId, 'status' => 'processed', 'attempts' => 2]);
            $this->assertSame('paid', $payment->processEvent($user, $payload, $gateway->sign($payload))['status']);
            $this->assertDatabaseHas('billing_payment_attempts', ['idempotency_key' => 'losing-attempt', 'status' => 'expired']);
            $this->postJson('/api/v1/billing/demo/checkout/'.$checkout['attempt'], ['outcome' => 'success'])->assertOk()->assertJsonPath('data.status', 'paid');
            $this->assertSame('paid', $payment->outcome($user, $checkout['attempt'], 'success')['status']);
            $this->assertDatabaseHas('billing_invoices', ['invoice_number' => $checkout['invoice_number'], 'status' => 'paid']);
            $this->assertDatabaseHas('billing_subscriptions', ['billing_account_id' => $account->id, 'status' => 'active', 'provider' => 'local_demo']);
            $this->assertNull(DB::table('billing_subscriptions')->where('billing_account_id', $account->id)->where('provider', 'local_demo')->value('renewal_at'));
            $entitlement = collect(app(BillingEntitlements::class)->forUser($user))->firstWhere('key', 'saved_searches.limit');
            $this->assertSame(25, $entitlement['value']);
            $this->assertSame(1, DB::table('billing_transactions')->where('provider', 'local_demo')->count());
            $this->assertSame($checkout['amount_minor'], (int) DB::table('billing_ledger_entries')->where('side', 'debit')->sum('amount_minor'));
            $this->assertSame($checkout['amount_minor'], (int) DB::table('billing_ledger_entries')->where('side', 'credit')->sum('amount_minor'));
            $otherAccounts = DB::table('billing_accounts')->where('id', '<>', $account->id)->orderBy('id')->limit(3)->pluck('owner_user_id');
            foreach (['failure', 'cancelled'] as $index => $outcome) {
                $demoUser = User::findOrFail($otherAccounts[$index]);
                $otherCheckout = $payment->checkout($demoUser, $price);
                $this->assertSame($outcome, $payment->outcome($demoUser, $otherCheckout['attempt'], $outcome)['status']);
                $this->assertDatabaseHas('billing_invoices', ['invoice_number' => $otherCheckout['invoice_number'], 'status' => 'void']);
            }
            $expiredUser = User::findOrFail($otherAccounts[2]);
            $expired = $payment->checkout($expiredUser, $price);
            DB::table('billing_payment_attempts')->where('idempotency_key', $expired['attempt'])->update(['expires_at' => now()->subMinute()]);
            try {
                $payment->outcome($expiredUser, $expired['attempt'], 'success');
                $this->fail('An expired checkout cannot succeed.');
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }
            $this->assertSame('cancelled', $payment->outcome($expiredUser, $expired['attempt'], 'cancelled')['status']);
            $this->assertSame(1, DB::table('billing_transactions')->count());
            $report = app(ReportingQuery::class)->overview(Request::create('/'))->getData(true);
            $this->assertSame(0, $report['data']['financial']['gross_collections_minor']);
            $this->assertSame(0, $report['data']['financial']['failed_payment_attempts']);
            $retirement = app(RetireDemoPaidSubscriptions::class);
            $this->assertSame(['eligible' => 1, 'blocked' => 0, 'retired' => 0, 'dry_run' => true], $retirement->run($finance, true));
            $this->assertSame(['eligible' => 1, 'blocked' => 0, 'retired' => 0, 'dry_run' => false], $retirement->run($finance, false));
            $this->assertSame(['eligible' => 0, 'blocked' => 0, 'retired' => 1, 'dry_run' => false], $retirement->run($finance, false));
            $this->assertDatabaseHas('billing_subscriptions', ['billing_account_id' => $account->id, 'status' => 'cancelled', 'provider' => 'local_demo', 'renewal_at' => null]);
            $this->assertSame(1, DB::table('billing_transactions')->where('provider', 'local_demo')->count());
            $this->assertSame($checkout['amount_minor'], (int) DB::table('billing_ledger_entries')->where('side', 'debit')->sum('amount_minor'));
            $this->assertSame($checkout['amount_minor'], (int) DB::table('billing_ledger_entries')->where('side', 'credit')->sum('amount_minor'));
            $this->assertDatabaseHas('billing_invoices', ['invoice_number' => $checkout['invoice_number'], 'status' => 'paid']);
            $regenerated = app(RegenerateDemoSubscriptions::class)->run($finance);
            $this->assertGreaterThan(0, $regenerated['created']);
            $retiredFree = app(RetireDemoSubscriptions::class)->run($finance, false);
            $this->assertSame($regenerated['created'], $retiredFree['eligible']);
            $this->assertGreaterThanOrEqual($regenerated['created'], $retiredFree['retired']);
            $secondAccount = DB::table('billing_accounts as a')->join('users as u', 'u.id', '=', 'a.owner_user_id')->join('billing_subscriptions as s', 's.billing_account_id', '=', 'a.id')
                ->where('a.kind', 'personal')->where('s.provider', null)->where('s.status', 'cancelled')->where('s.plan_version_id', DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('p.code', 'free')->where('v.interval', 'month')->where('v.amount_minor', 0)->select('v.id')->limit(1))
                ->whereIn('u.public_id', DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'users')->where('created_by_batch', true)->select('record_id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('billing_invoices as i')->whereColumn('i.billing_account_id', 'a.id'))
                ->orderBy('a.id')->first(['a.id', 'u.id as owner_user_id']);
            $this->assertNotNull($secondAccount);
            $secondUser = User::findOrFail($secondAccount->owner_user_id);
            $secondCheckout = $payment->checkout($secondUser, $price);
            $this->assertSame('paid', $payment->outcome($secondUser, $secondCheckout['attempt'], 'success')['status']);
            $this->assertSame(['eligible' => 1, 'blocked' => 0, 'retired' => 1, 'dry_run' => true], $retirement->run($finance, true));
            $this->assertSame(['eligible' => 1, 'blocked' => 0, 'retired' => 1, 'dry_run' => false], $retirement->run($finance, false));
            $this->assertSame(['eligible' => 0, 'blocked' => 0, 'retired' => 2, 'dry_run' => false], $retirement->run($finance, false));
            $this->assertSame(2, DB::table('billing_transactions')->where('provider', 'local_demo')->count());
            $this->assertSame($checkout['amount_minor'] + $secondCheckout['amount_minor'], (int) DB::table('billing_ledger_entries')->where('side', 'debit')->sum('amount_minor'));
            $this->assertSame($checkout['amount_minor'] + $secondCheckout['amount_minor'], (int) DB::table('billing_ledger_entries')->where('side', 'credit')->sum('amount_minor'));
            $gateway = app(LocalDemoGateway::class);
            $this->assertFalse($gateway->verifyWebhook('tampered', $gateway->sign('original'), 'test'));
            $this->assertFalse($gateway->verifyWebhook('original', $gateway->sign('original'), 'live'));
            config(['demo.payment_enabled' => false]);
            $this->expectException(RuntimeException::class);
            $gateway->assertAvailable();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_home_city_resolution_requires_contained_accurate_coverage(): void
    {
        $this->useIsolatedTestGuard();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->postJson('/api/v1/catalog/resolve-home-city', ['latitude' => 10.3157, 'longitude' => 123.8854, 'accuracy' => 50])->assertOk()->assertJsonPath('data.city.name', 'Cebu City');
            $this->postJson('/api/v1/catalog/resolve-home-city', ['latitude' => 14.5995, 'longitude' => 120.9842, 'accuracy' => 50])->assertOk()->assertJsonPath('data.city', null);
            $this->postJson('/api/v1/catalog/resolve-home-city', ['latitude' => 10.3157, 'longitude' => 123.8854, 'accuracy' => 1001])->assertUnprocessable();
            // Pinned Cebu City coastline vertex: the accuracy circle extends
            // outside the shape, so this must remain an uncertain result.
            $this->postJson('/api/v1/catalog/resolve-home-city', ['latitude' => 10.272183492000067, 'longitude' => 123.90442024900005, 'accuracy' => 5])
                ->assertOk()->assertJsonPath('data.city', null)->assertJsonPath('data.reason', 'uncertain_or_outside_coverage');
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_registered_demo_development_retirement_is_idempotent_and_preserves_history(): void
    {
        $this->useIsolatedTestGuard();
        $actor = $this->person('platform-administrator');
        $actor->forceFill(['two_factor_confirmed_at' => now()])->save();
        $batch = strtolower((string) Str::ulid());
        DB::table('demo_seed_batches')->insert(['id' => $batch, 'profile' => 'small', 'random_seed' => 8, 'generator_version' => 'test', 'reference_date' => now()->toDateString(), 'status' => 'completed', 'counts' => '{}', 'started_at' => now(), 'completed_at' => now()]);
        $developer = DB::table('condo_developers')->insertGetId(['name' => 'Fictional demo developer', 'slug' => 'fictional-demo-developer', 'status' => 'active']);
        $development = strtolower((string) Str::ulid());
        $id = DB::table('condo_developments')->insertGetId(['public_id' => $development, 'developer_id' => $developer, 'name' => 'Illustrative demo development', 'slug' => 'illustrative-demo-development', 'status' => 'pre_selling', 'is_published' => true]);
        DB::table('demo_seed_records')->insert(['batch_id' => $batch, 'resource' => 'condo_developments', 'record_id' => $development, 'created_by_batch' => true]);
        DB::table('condo_development_status_history')->insert(['development_id' => $id, 'previous_status' => null, 'status' => 'pre_selling', 'reason' => 'Fictional test history', 'actor_id' => $actor->id, 'recorded_at' => now()]);

        $action = app(RetireDemoDevelopments::class);
        $this->assertSame(['eligible' => 1, 'blocked' => 0, 'already_unpublished' => 0, 'dry_run' => true], $action->run($actor, true));
        $this->assertDatabaseHas('condo_developments', ['id' => $id, 'is_published' => true]);
        $this->assertSame(['eligible' => 1, 'blocked' => 0, 'already_unpublished' => 0, 'dry_run' => false], $action->run($actor, false));
        $this->assertSame(['eligible' => 0, 'blocked' => 0, 'already_unpublished' => 1, 'dry_run' => false], $action->run($actor, false));
        $this->assertDatabaseHas('condo_developments', ['id' => $id, 'is_published' => false, 'status' => 'pre_selling']);
        $this->assertSame(1, DB::table('condo_development_status_history')->where('development_id', $id)->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'demo.developments_unpublished', 'target_id' => $batch]);
    }

    public function test_populated_retirement_reports_committed_categories_and_resumes_after_permission_recovery(): void
    {
        $this->useIsolatedTestGuard();
        app(CatalogConfiguration::class)->sync();
        app(ConfigureBilling::class)->handle();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $this->artisan('iestra:demo:catalog')->assertSuccessful();
            $this->artisan('iestra:demo:billing')->assertSuccessful();
            $actor = $this->person('platform-administrator', ['two_factor_confirmed_at' => now()]);
            $developmentCount = DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'condo_developments')->count();
            $subscriptionCount = DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'billing_subscriptions')->count();
            try {
                app(RetireDemoBatch::class)->run($actor, false);
                $this->fail('Retirement without billing permission should stop after catalog domains.');
            } catch (DemoBatchRetirementException $exception) {
                $this->assertSame(['listings', 'developments'], array_keys($exception->completed));
                $this->assertSame(403, $exception->getPrevious()?->getStatusCode());
            }
            $operation = DB::table('demo_retirement_operations')->where('batch_id', $batch['id'])->first();
            $this->assertNotNull($operation);
            $this->assertSame($actor->id, (int) $operation->actor_id);
            $this->assertSame('retire:'.$batch['id'], $operation->operation_key);
            $this->assertSame(2, DB::table('demo_retirement_operation_events')->where('operation_id', $operation->id)->where('event', 'domain_completed')->count());
            $this->assertSame(1, DB::table('demo_retirement_operation_events')->where('operation_id', $operation->id)->where('event', 'interrupted')->count());
            $this->assertSame(0, DB::table('condo_developments')->where('is_published', true)->count());
            $billingPermission = DB::table('permissions')->where('key', 'billing.grants.manage')->value('id');
            DB::table('role_permissions')->insertOrIgnore(['role_id' => DB::table('roles')->where('key', 'platform-administrator')->value('id'), 'permission_id' => $billingPermission]);
            $result = app(RetireDemoBatch::class)->run($actor->refresh(), false);
            $this->assertFalse($result['dry_run']);
            $this->assertSame(0, $result['domains']['developments']['eligible']);
            $this->assertSame($developmentCount, $result['domains']['developments']['already_unpublished']);
            $this->assertSame($subscriptionCount, DB::table('billing_subscriptions')->where('status', 'cancelled')->whereNull('provider')->count());
            $this->assertSame(0, DB::table('condo_developments')->where('is_published', true)->count());
            $repeated = app(RetireDemoBatch::class)->run($actor, false);
            $this->assertSame($developmentCount, $repeated['domains']['developments']['already_unpublished']);
            $this->assertSame(1, DB::table('demo_retirement_operations')->where('batch_id', $batch['id'])->count());
            $this->assertGreaterThanOrEqual(2, DB::table('demo_retirement_operation_events')->where('operation_id', $operation->id)->where('event', 'completed')->count());
            $differentActor = $this->person('platform-administrator', ['two_factor_confirmed_at' => now()]);
            try {
                app(RetireDemoBatch::class)->run($differentActor, false);
                $this->fail('A retirement operation must remain bound to its original actor.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('bound to a different actor or batch', $exception->getMessage());
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_populated_reset_retires_without_deleting_history_and_generates_a_distinct_batch(): void
    {
        $this->useIsolatedTestGuard();
        app(CatalogConfiguration::class)->sync();
        app(ConfigureBilling::class)->handle();
        $source = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$source['id'].'.json');
        try {
            $this->artisan('iestra:demo:catalog')->assertSuccessful();
            $this->artisan('iestra:demo:billing')->assertSuccessful();
            $actor = $this->person('platform-administrator', ['two_factor_confirmed_at' => now()]);
            $roleId = DB::table('roles')->where('key', 'platform-administrator')->value('id');
            $permissionIds = DB::table('permissions')->whereIn('key', ['catalog.manage', 'condo.manage', 'billing.grants.manage'])->pluck('id');
            DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $permissionIds)->delete();
            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
            $original = [
                'users' => DB::table('demo_seed_records')->where('batch_id', $source['id'])->where('resource', 'users')->count(),
                'properties' => DB::table('demo_seed_records')->where('batch_id', $source['id'])->where('resource', 'properties')->count(),
                'history' => DB::table('listing_status_history')->count(),
                'transactions' => DB::table('billing_transactions')->count(),
            ];
            app(RetireDemoBatch::class)->run($actor, false);
            $preview = app(ResetDemoBatch::class)->run($actor, 'small', 43, true);
            $this->assertTrue($preview['dry_run']);
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $source['id'], 'status' => 'completed']);
            $this->assertSame(1, DB::table('demo_seed_batches')->count());

            $result = app(ResetDemoBatch::class)->run($actor, 'small', 43, false);
            $this->assertFalse($result['dry_run']);
            $this->assertNotSame($source['id'], $result['replacement_batch']);
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $source['id'], 'status' => 'retired']);
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $result['replacement_batch'], 'profile' => 'small', 'random_seed' => 43, 'status' => 'completed']);
            $this->assertSame($original['users'], DB::table('demo_seed_records')->where('batch_id', $source['id'])->where('resource', 'users')->count());
            $this->assertSame($original['properties'], DB::table('demo_seed_records')->where('batch_id', $source['id'])->where('resource', 'properties')->count());
            $this->assertGreaterThanOrEqual($original['history'], DB::table('listing_status_history')->count());
            $this->assertSame($original['transactions'], DB::table('billing_transactions')->count());
            $this->assertSame(15, DB::table('demo_seed_records')->where('batch_id', $result['replacement_batch'])->where('resource', 'users')->count());
            $this->assertSame(12, DB::table('demo_seed_records')->where('batch_id', $result['replacement_batch'])->where('resource', 'properties')->count());
            $this->assertSame(10, DB::table('demo_seed_records')->where('batch_id', $result['replacement_batch'])->where('resource', 'condo_developments')->count());
            $this->assertSame(10, DB::table('demo_seed_records')->where('batch_id', $result['replacement_batch'])->where('resource', 'billing_subscriptions')->count());
            $this->assertTrue(DB::table('users')->where('email', 'buyer+'.substr($result['replacement_batch'], -8).'@demo.example.test')->exists());
            $this->assertSame(1, DB::table('demo_retirement_operations')->where('operation_key', 'reset:'.$source['id'].':small:43')->count());
        } finally {
            foreach (DB::table('demo_retirement_operations')->whereNotNull('replacement_batch_id')->pluck('replacement_batch_id') as $replacementId) {
                $credentialPath = storage_path('app/private/iestra-demo-'.$replacementId.'.json');
                if (is_file($credentialPath)) {
                    unlink($credentialPath);
                }
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_completed_standalone_retirement_does_not_block_populated_reset_preview(): void
    {
        $this->useIsolatedTestGuard();
        $batch = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$batch['id'].'.json');
        try {
            $actor = $this->person('platform-administrator', ['two_factor_confirmed_at' => now()]);
            $roleId = DB::table('roles')->where('key', 'platform-administrator')->value('id');
            $permissionIds = DB::table('permissions')->whereIn('key', ['catalog.manage', 'condo.manage', 'billing.grants.manage'])->pluck('id');
            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }

            app(RetireDemoBatch::class)->run($actor, false);
            $operation = DB::table('demo_retirement_operations')->where('batch_id', $batch['id'])->firstOrFail();
            $this->assertNull($operation->target_profile);
            $this->assertSame(1, DB::table('demo_retirement_operation_events')->where('operation_id', $operation->id)->where('event', 'completed')->count());

            $preview = app(ResetDemoBatch::class)->run($actor, 'small', 43, true);

            $this->assertTrue($preview['dry_run']);
            $this->assertSame($batch['id'], $preview['source_batch']);
            $this->assertArrayNotHasKey('pending_operation', $preview);
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $batch['id'], 'status' => 'completed']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_standard_populated_reset_retires_and_regenerates_full_registered_targets(): void
    {
        $this->useIsolatedTestGuard();
        Storage::fake('s3');
        config(['catalog.media_disk' => 's3']);
        app(CatalogConfiguration::class)->sync();
        app(ConfigureBilling::class)->handle();
        $source = app(DemoSeeder::class)->seed('standard', 42);
        $path = storage_path('app/private/iestra-demo-'.$source['id'].'.json');
        try {
            $this->artisan('iestra:demo:catalog')->assertSuccessful();
            $this->artisan('iestra:demo:billing')->assertSuccessful();
            $actor = $this->person('platform-administrator', ['two_factor_confirmed_at' => now()]);
            $roleId = DB::table('roles')->where('key', 'platform-administrator')->value('id');
            $permissionIds = DB::table('permissions')->whereIn('key', ['catalog.manage', 'condo.manage', 'billing.grants.manage'])->pluck('id');
            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }

            $result = app(ResetDemoBatch::class)->run($actor, 'standard', 43, false);
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $source['id'], 'status' => 'retired']);
            $this->assertDatabaseHas('demo_seed_batches', ['id' => $result['replacement_batch'], 'profile' => 'standard', 'random_seed' => 43, 'status' => 'completed']);
            foreach ([['users', 100], ['properties', 24], ['condo_developments', 16], ['billing_subscriptions', 60]] as [$resource, $expected]) {
                $this->assertSame($expected, DB::table('demo_seed_records')->where('batch_id', $result['replacement_batch'])->where('resource', $resource)->count(), $resource.' registry count');
            }
            foreach ([['property_media', 3], ['condo_project_media', 3]] as [$resource, $expected]) {
                $this->assertSame($expected, DB::table('demo_seed_records')->where('batch_id', $result['replacement_batch'])->where('resource', $resource)->count(), $resource.' registry count');
                $this->assertSame($expected, DB::table($resource)->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $result['replacement_batch'])->where('resource', $resource)->select('record_id'))->where('status', 'ready')->count(), $resource.' ready count');
            }
            app(CatalogSeeder::class)->create($result['replacement_batch']);
            $this->assertSame(3, DB::table('demo_seed_records')->where('batch_id', $result['replacement_batch'])->where('resource', 'property_media')->count());
            $this->assertSame(3, DB::table('demo_seed_records')->where('batch_id', $result['replacement_batch'])->where('resource', 'condo_project_media')->count());
            $this->assertSame(100, DB::table('users')->where('email', 'like', '%+'.substr($result['replacement_batch'], -8).'@demo.example.test')->count());
            $this->assertSame(1, DB::table('demo_retirement_operation_events')->where('event', 'reset_completed')->count());
        } finally {
            foreach (DB::table('demo_retirement_operations')->whereNotNull('replacement_batch_id')->pluck('replacement_batch_id') as $replacementId) {
                $credentialPath = storage_path('app/private/iestra-demo-'.$replacementId.'.json');
                if (is_file($credentialPath)) {
                    unlink($credentialPath);
                }
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_populated_reset_resumes_after_identity_catalog_and_billing_commit_gaps(): void
    {
        $this->useIsolatedTestGuard();
        Storage::fake('s3');
        config(['catalog.media_disk' => 's3']);
        app(CatalogConfiguration::class)->sync();
        app(ConfigureBilling::class)->handle();
        $source = app(DemoSeeder::class)->seed('small', 42);
        $path = storage_path('app/private/iestra-demo-'.$source['id'].'.json');
        try {
            $this->artisan('iestra:demo:catalog')->assertSuccessful();
            $this->artisan('iestra:demo:billing')->assertSuccessful();
            $actor = $this->person('platform-administrator', ['two_factor_confirmed_at' => now()]);
            $roleId = DB::table('roles')->where('key', 'platform-administrator')->value('id');
            $permissionIds = DB::table('permissions')->whereIn('key', ['catalog.manage', 'condo.manage', 'billing.grants.manage'])->pluck('id');
            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }

            foreach (['identity_batch_ready', 'catalog_ready', 'billing_ready'] as $index => $checkpoint) {
                $seed = 43 + $index;
                $this->app->instance(DemoOperationJournal::class, new class($checkpoint) extends DemoOperationJournal
                {
                    private bool $armed = true;

                    public function __construct(private string $checkpoint) {}

                    public function record(string $operationId, string $event, array $outcome): void
                    {
                        if ($this->armed && $event === $this->checkpoint) {
                            $this->armed = false;
                            throw new RuntimeException('Simulated process loss after committed phase.');
                        }
                        parent::record($operationId, $event, $outcome);
                    }
                });
                try {
                    app(ResetDemoBatch::class)->run($actor, 'small', $seed, false);
                    $this->fail('The injected process interruption should stop this reset attempt.');
                } catch (RuntimeException $exception) {
                    $this->assertSame('Simulated process loss after committed phase.', $exception->getMessage());
                }
                $operation = DB::table('demo_retirement_operations')->where('target_profile', 'small')->where('target_seed', $seed)->firstOrFail();
                $replacementId = $operation->replacement_batch_id;
                $this->assertSame($replacementId, DB::table('demo_seed_batches')->where('id', $replacementId)->value('id'));
                if ($index === 0) {
                    foreach ([[$actor, $seed + 1], [$this->person('platform-administrator', ['two_factor_confirmed_at' => now()]), $seed]] as [$requestActor, $requestSeed]) {
                        try {
                            app(ResetDemoBatch::class)->run($requestActor, 'small', $requestSeed, false);
                            $this->fail('A pending reset must block a different actor or target.');
                        } catch (RuntimeException $exception) {
                            $this->assertStringContainsString($operation->id, $exception->getMessage());
                        }
                    }
                }
                if ($checkpoint === 'identity_batch_ready') {
                    $this->assertSame(0, DB::table('demo_seed_records')->where('batch_id', $replacementId)->where('resource', 'property_sources')->count());
                } elseif ($checkpoint === 'catalog_ready') {
                    $this->assertSame(12, DB::table('demo_seed_records')->where('batch_id', $replacementId)->where('resource', 'properties')->count());
                    $this->assertSame(3, DB::table('property_media as m')->join('demo_seed_records as r', 'r.record_id', '=', 'm.public_id')->where('r.batch_id', $replacementId)->where('m.status', 'ready')->count());
                } else {
                    $this->assertSame(10, DB::table('demo_seed_records')->where('batch_id', $replacementId)->where('resource', 'billing_subscriptions')->count());
                }
                $this->app->forgetInstance(DemoOperationJournal::class);
                $resumed = app(ResetDemoBatch::class)->run($actor, 'small', $seed, false);
                $this->assertSame($replacementId, $resumed['replacement_batch']);
                $this->assertSame(1, DB::table('demo_retirement_operation_events')->where('operation_id', $operation->id)->where('event', 'reset_completed')->count());
            }
        } finally {
            $this->app->forgetInstance(DemoOperationJournal::class);
            foreach (DB::table('demo_retirement_operations')->whereNotNull('replacement_batch_id')->pluck('replacement_batch_id') as $replacementId) {
                $credentialPath = storage_path('app/private/iestra-demo-'.$replacementId.'.json');
                if (is_file($credentialPath)) {
                    unlink($credentialPath);
                }
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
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
            $this->assertSame(3, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'property_media')->count());
            $this->assertSame(3, DB::table('property_media')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'property_media')->select('record_id'))->where('status', 'ready')->where('alt', 'like', 'Illustrative demo image%')->where('reuse_authorization', 'like', 'Illustrative demo image only%')->count());
            $this->assertSame(3, DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'condo_project_media')->count());
            $this->assertSame(3, DB::table('condo_project_media')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch['id'])->where('resource', 'condo_project_media')->select('record_id'))->where('status', 'ready')->where('alt', 'like', 'Illustrative demo image%')->where('reuse_authorization', 'like', 'Illustrative demo image only%')->count());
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
