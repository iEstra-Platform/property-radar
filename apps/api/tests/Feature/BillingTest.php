<?php

namespace Tests\Feature;

use App\Modules\Billing\Application\ConfigureBilling;
use App\Modules\Billing\Application\ProcessPayMongoEvent;
use App\Modules\Billing\Domain\PaymentGateway;
use App\Modules\Billing\Infrastructure\ProcessBillingWebhook;
use App\Modules\Identity\Application\IdentityConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithIdentity;
use Tests\TestCase;

final class BillingTest extends TestCase
{
    private const PASSWORD = 'Fixture-password-123!';

    use InteractsWithIdentity;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials()->withHeader('Origin', 'http://localhost:8080');
        app(IdentityConfiguration::class)->sync();
        app(ConfigureBilling::class)->handle();
        config(['billing.environment' => 'test']);
    }

    public function test_plan_prices_are_server_configured_and_publicly_readable(): void
    {
        $this->getJson('/api/v1/billing/plans')->assertOk()->assertJsonPath('data.data.0.currency', 'PHP');
        $this->assertSame(5, DB::table('billing_plans')->count());
        $this->assertSame(10, DB::table('billing_plan_versions')->count());
    }

    public function test_billing_administration_grids_use_unknown_totals_and_has_more_pagination(): void
    {
        $finance = $this->person('finance-administrator');
        $this->login($finance, true);

        $this->getJson('/api/v1/admin/billing/accounts?per_page=25')->assertOk()
            ->assertJsonPath('pagination.total', null)
            ->assertJsonPath('pagination.per_page', 25)
            ->assertJsonPath('pagination.has_more', false);
    }

    public function test_checkout_uses_server_price_and_refuses_unconfigured_provider(): void
    {
        $user = $this->person();
        $this->login($user);
        $version = DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('p.code', 'investor-pro')->where('v.interval', 'month')->value('v.public_id');
        $this->postJson('/api/v1/billing/checkout', ['price_id' => $version, 'amount_minor' => 1])->assertServiceUnavailable();
        $invoice = DB::table('billing_invoices')->first();
        $this->assertNotNull($invoice);
        $this->assertSame('void', $invoice->status);
        $this->assertSame(49_900, (int) $invoice->total_minor);
        $this->assertSame('cancelled', DB::table('billing_subscriptions')->value('status'));
    }

    public function test_checkout_cannot_use_another_persons_billing_account(): void
    {
        $user = $this->person();
        $other = $this->person();
        $account = DB::table('billing_accounts')->insertGetId(['owner_user_id' => $other->id, 'kind' => 'personal', 'currency' => 'PHP', 'created_at' => now(), 'updated_at' => now()]);
        $accountPublic = DB::table('billing_accounts')->where('id', $account)->value('public_id');
        $version = DB::table('billing_plan_versions')->where('amount_minor', '>', 0)->value('public_id');
        $this->login($user);
        $this->postJson('/api/v1/billing/checkout', ['price_id' => $version, 'billing_account_id' => $accountPublic])->assertNotFound();
        $this->assertDatabaseCount('billing_invoices', 0);
    }

    public function test_invalid_webhook_signature_is_rejected_before_event_storage(): void
    {
        $gateway = \Mockery::mock(PaymentGateway::class);
        $gateway->shouldReceive('verifyWebhook')->once()->andReturn(false);
        $this->app->instance(PaymentGateway::class, $gateway);
        $this->call('POST', '/api/v1/webhooks/paymongo', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYMONGO_SIGNATURE' => 'invalid'], '{"data":{"id":"evt_1","type":"checkout_session.payment.paid","livemode":false,"data":{"id":"cs_1","attributes":{}}}}')->assertUnauthorized();
        $this->assertSame(0, DB::table('billing_webhook_events')->count());
    }

    public function test_duplicate_signed_webhook_is_durably_deduplicated(): void
    {
        Queue::fake();
        $gateway = \Mockery::mock(PaymentGateway::class);
        $gateway->shouldReceive('verifyWebhook')->twice()->andReturn(true);
        $this->app->instance(PaymentGateway::class, $gateway);
        $body = '{"data":{"id":"evt_repeat","type":"checkout_session.payment.paid","livemode":false,"data":{"id":"cs_1","attributes":{"reference_number":"PR-202612-00000001","payments":[]}}}}';
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/api/v1/webhooks/paymongo', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYMONGO_SIGNATURE' => 'signature'], $body)->assertOk();
        }
        $this->assertSame(1, DB::table('billing_webhook_events')->count());
        $this->assertTrue(DB::table('billing_webhook_events')->where('provider_event_id', 'evt_repeat')->where('status', 'queued')->exists());
        Queue::assertPushed(ProcessBillingWebhook::class, 1);
    }

    public function test_paid_webhook_checks_amount_and_currency_before_activation_and_posts_balanced_ledger(): void
    {
        $user = $this->person();
        $accountId = DB::table('billing_accounts')->insertGetId(['owner_user_id' => $user->id, 'kind' => 'personal', 'currency' => 'PHP', 'created_at' => now(), 'updated_at' => now()]);
        $version = DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('p.code', 'investor-pro')->where('v.interval', 'month')->first(['v.id', 'v.amount_minor', 'v.currency']);
        $subscriptionId = DB::table('billing_subscriptions')->insertGetId(['billing_account_id' => $accountId, 'plan_version_id' => $version->id, 'status' => 'pending_activation', 'created_at' => now(), 'updated_at' => now()]);
        $invoiceId = DB::table('billing_invoices')->insertGetId(['invoice_number' => 'PR-TEST-001', 'billing_account_id' => $accountId, 'subscription_id' => $subscriptionId, 'plan_version_id' => $version->id, 'status' => 'open', 'currency' => 'PHP', 'subtotal_minor' => $version->amount_minor, 'total_minor' => $version->amount_minor, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('billing_payment_attempts')->insert(['invoice_id' => $invoiceId, 'provider' => 'paymongo', 'idempotency_key' => 'test-attempt-001', 'provider_checkout_ref' => 'cs_1', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $eventId = DB::table('billing_webhook_events')->insertGetId(['provider' => 'paymongo', 'environment' => 'test', 'provider_event_id' => 'evt_pay', 'event_type' => 'checkout_session.payment.paid', 'payload' => json_encode(['checkout_session' => ['id' => 'cs_1', 'attributes' => ['reference_number' => 'PR-TEST-001', 'payments' => [['id' => 'pay_1', 'attributes' => ['amount' => (int) $version->amount_minor, 'currency' => 'PHP', 'status' => 'paid', 'fee' => 300, 'net_amount' => (int) $version->amount_minor - 300, 'source' => ['type' => 'gcash']]]]]]], JSON_THROW_ON_ERROR), 'status' => 'queued', 'received_at' => now()]);
        app(ProcessPayMongoEvent::class)->handle($eventId);
        $this->assertSame('paid', DB::table('billing_invoices')->where('id', $invoiceId)->value('status'));
        $this->assertSame('active', DB::table('billing_subscriptions')->where('billing_account_id', $accountId)->value('status'));
        $this->assertSame(2, DB::table('billing_ledger_entries')->where('transaction_id', DB::table('billing_transactions')->value('id'))->count());
        $this->assertSame((int) $version->amount_minor, (int) DB::table('billing_ledger_entries')->where('side', 'debit')->sum('amount_minor'));
        $this->assertSame((int) $version->amount_minor, (int) DB::table('billing_ledger_entries')->where('side', 'credit')->sum('amount_minor'));
        app(ProcessPayMongoEvent::class)->handle($eventId);
        $this->assertSame(1, DB::table('billing_transactions')->count());
        $this->assertSame(1, DB::table('billing_subscriptions')->count());

        // A distinct delivery for the same payment is safe; a different
        // payment for an already paid invoice must not be silently accepted.
        $original = DB::table('billing_webhook_events')->where('id', $eventId)->first();
        $replayId = DB::table('billing_webhook_events')->insertGetId(['provider' => 'paymongo', 'environment' => 'test', 'provider_event_id' => 'evt_pay_replay', 'event_type' => $original->event_type, 'payload' => $original->payload, 'status' => 'queued', 'received_at' => now()]);
        app(ProcessPayMongoEvent::class)->handle($replayId);
        $this->assertSame('processed', DB::table('billing_webhook_events')->where('id', $replayId)->value('status'));

        $unknownSession = json_decode($original->payload, true, flags: JSON_THROW_ON_ERROR);
        $unknownSession['checkout_session']['id'] = 'cs_unknown';
        $unknownId = DB::table('billing_webhook_events')->insertGetId(['provider' => 'paymongo', 'environment' => 'test', 'provider_event_id' => 'evt_unknown_session', 'event_type' => $original->event_type, 'payload' => json_encode($unknownSession, JSON_THROW_ON_ERROR), 'status' => 'queued', 'received_at' => now()]);
        try {
            app(ProcessPayMongoEvent::class)->handle($unknownId);
            $this->fail('A paid event without a stored checkout attempt must not confirm an invoice.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('provider_checkout_attempt_missing', $exception->getMessage());
        }
        $this->assertSame('queued', DB::table('billing_webhook_events')->where('id', $unknownId)->value('status'));
        $this->assertSame(1, DB::table('billing_transactions')->count());

        $payload = json_decode($original->payload, true, flags: JSON_THROW_ON_ERROR);
        $payload['checkout_session']['attributes']['payments'][0]['id'] = 'pay_other';
        $conflictId = DB::table('billing_webhook_events')->insertGetId(['provider' => 'paymongo', 'environment' => 'test', 'provider_event_id' => 'evt_pay_conflict', 'event_type' => $original->event_type, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'status' => 'queued', 'received_at' => now()]);
        try {
            app(ProcessPayMongoEvent::class)->handle($conflictId);
            $this->fail('A different payment must require reconciliation.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('paid_invoice_payment_conflict', $exception->getMessage());
        }
        $this->assertSame('queued', DB::table('billing_webhook_events')->where('id', $conflictId)->value('status'));
        $this->assertSame(1, DB::table('billing_transactions')->count());
    }

    public function test_webhook_payment_amount_mismatch_cannot_activate_subscription(): void
    {
        $user = $this->person();
        $accountId = DB::table('billing_accounts')->insertGetId(['owner_user_id' => $user->id, 'kind' => 'personal', 'currency' => 'PHP', 'created_at' => now(), 'updated_at' => now()]);
        $versionId = DB::table('billing_plan_versions')->where('interval', 'month')->where('amount_minor', '>', 0)->value('id');
        $invoiceId = DB::table('billing_invoices')->insertGetId(['invoice_number' => 'PR-TEST-002', 'billing_account_id' => $accountId, 'plan_version_id' => $versionId, 'status' => 'open', 'currency' => 'PHP', 'subtotal_minor' => 49900, 'total_minor' => 49900, 'created_at' => now(), 'updated_at' => now()]);
        $eventId = DB::table('billing_webhook_events')->insertGetId(['provider' => 'paymongo', 'environment' => 'test', 'provider_event_id' => 'evt_bad', 'event_type' => 'checkout_session.payment.paid', 'payload' => json_encode(['checkout_session' => ['id' => 'cs_2', 'attributes' => ['reference_number' => 'PR-TEST-002', 'payments' => [['id' => 'pay_2', 'attributes' => ['amount' => 1, 'currency' => 'PHP', 'status' => 'paid']]]]]]), 'status' => 'queued', 'received_at' => now()]);
        try {
            app(ProcessPayMongoEvent::class)->handle($eventId);
            $this->fail('Expected amount verification to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('amount_mismatch', $exception->getMessage());
        }
        $this->assertSame('open', DB::table('billing_invoices')->where('id', $invoiceId)->value('status'));
        $this->assertSame(0, DB::table('billing_subscriptions')->count());
    }

    public function test_complimentary_grants_require_finance_authorization_and_are_audited(): void
    {
        $owner = $this->person('buyer');
        $account = DB::table('billing_accounts')->insertGetId(['owner_user_id' => $owner->id, 'kind' => 'personal', 'currency' => 'PHP', 'created_at' => now(), 'updated_at' => now()]);
        $publicAccount = DB::table('billing_accounts')->where('id', $account)->value('public_id');
        $version = DB::table('billing_plan_versions')->where('amount_minor', '>', 0)->value('public_id');
        $this->login($owner, true);
        $this->postJson("/api/v1/admin/billing/accounts/{$publicAccount}/grants", ['plan_version_id' => $version, 'reason' => 'Approved customer accommodation'])->assertForbidden();

        $finance = $this->person('finance-administrator');
        $this->login($finance, true);
        $response = $this->postJson("/api/v1/admin/billing/accounts/{$publicAccount}/grants", ['plan_version_id' => $version, 'reason' => 'Approved customer accommodation'])->assertCreated();
        $grant = $response->json('data.grant.public_id');
        $this->assertNotNull($grant);
        $this->assertSame(1, DB::table('billing_entitlement_grants')->where('account_id', $account)->count());
        $this->assertSame(0, DB::table('billing_transactions')->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'billing.entitlement_granted', 'target_id' => $publicAccount]);
        $this->deleteJson("/api/v1/admin/billing/grants/{$grant}", ['reason' => 'Temporary access ended'])->assertOk();
        $this->assertNotNull(DB::table('billing_entitlement_grants')->where('public_id', $grant)->value('revoked_at'));
        $this->assertDatabaseHas('audit_events', ['action' => 'billing.entitlement_revoked', 'target_id' => $grant]);
    }
}
