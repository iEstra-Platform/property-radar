<?php

namespace Tests\Feature;

use App\Modules\Billing\Application\ConfigureBilling;
use App\Modules\Identity\Application\IdentityConfiguration;
use App\Modules\Reporting\Infrastructure\BuildReportExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithIdentity;
use Tests\TestCase;

final class ReportingTest extends TestCase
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
    }

    public function test_reporting_is_protected_and_does_not_report_mrr_for_manual_renewal_subscriptions(): void
    {
        $buyer = $this->person();
        $finance = $this->person('finance-administrator');

        $this->login($buyer);
        $this->getJson('/api/v1/admin/reports/overview')->assertForbidden();

        $this->login($finance, true);
        $response = $this->getJson('/api/v1/admin/reports/overview')->assertOk();
        $response->assertJsonPath('data.subscriptions.recurring_commitments', null);
        $this->assertNull($response->json('data.subscriptions.mrr_minor'));
        $response->assertJsonPath('data.financial.gross_collections_minor', 0);
    }

    public function test_transaction_report_is_paginated_and_detail_omits_internal_ids(): void
    {
        $buyer = $this->person();
        $account = DB::table('billing_accounts')->insertGetId(['owner_user_id' => $buyer->id, 'kind' => 'personal', 'currency' => 'PHP', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('billing_transactions')->insertGetId(['account_id' => $account, 'provider' => 'paymongo', 'provider_transaction_ref' => 'pay_report_test', 'transaction_type' => 'charge', 'currency' => 'PHP', 'gross_minor' => 10000, 'gateway_fee_minor' => 300, 'settlement_minor' => 9700, 'status' => 'confirmed', 'paid_at' => now(), 'created_at' => now()]);
        $publicId = DB::table('billing_transactions')->where('id', $id)->value('public_id');
        $finance = $this->person('finance-administrator');
        $this->login($finance, true);

        $this->getJson('/api/v1/admin/reports/transactions?per_page=25')->assertOk()->assertJsonPath('pagination.total', null)->assertJsonPath('pagination.has_more', false)->assertJsonPath('data.0.reference', 'pay_report_test');
        $detail = $this->getJson("/api/v1/admin/reports/transactions/{$publicId}")->assertOk();
        $detail->assertJsonPath('data.transaction.provider_transaction_ref', 'pay_report_test');
        $this->assertArrayNotHasKey('internal_id', $detail->json('data.transaction'));
    }

    public function test_overview_distinguishes_confirmed_collections_refunds_fees_settlements_and_open_invoices(): void
    {
        $buyer = $this->person();
        $finance = $this->person('finance-administrator');
        $account = DB::table('billing_accounts')->insertGetId(['owner_user_id' => $buyer->id, 'kind' => 'personal', 'currency' => 'PHP', 'created_at' => now(), 'updated_at' => now()]);
        $invoice = DB::table('billing_invoices')->insertGetId(['invoice_number' => 'PR-REPORT-OPEN', 'billing_account_id' => $account, 'status' => 'open', 'currency' => 'PHP', 'subtotal_minor' => 4000, 'total_minor' => 4000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('billing_transactions')->insert(['account_id' => $account, 'invoice_id' => $invoice, 'provider' => 'paymongo', 'provider_transaction_ref' => 'pay_report_charge', 'transaction_type' => 'charge', 'currency' => 'PHP', 'gross_minor' => 10000, 'gateway_fee_minor' => 300, 'settlement_minor' => 9700, 'status' => 'confirmed', 'paid_at' => now(), 'created_at' => now()]);
        DB::table('billing_transactions')->insert(['account_id' => $account, 'provider' => 'paymongo', 'provider_transaction_ref' => 'pay_report_chargeback', 'transaction_type' => 'chargeback', 'currency' => 'PHP', 'gross_minor' => 500, 'status' => 'confirmed', 'paid_at' => now(), 'created_at' => now()]);
        $chargeId = DB::table('billing_transactions')->where('provider_transaction_ref', 'pay_report_charge')->value('id');
        DB::table('billing_refunds')->insert(['transaction_id' => $chargeId, 'amount_minor' => 2000, 'status' => 'succeeded', 'reason' => 'Provider confirmed test refund', 'requested_by' => $finance->id, 'approved_by' => $finance->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('billing_payment_attempts')->insert(['invoice_id' => $invoice, 'provider' => 'paymongo', 'idempotency_key' => 'report-failed-attempt', 'status' => 'failed', 'created_at' => now(), 'updated_at' => now()]);
        $this->login($finance, true);

        $response = $this->getJson('/api/v1/admin/reports/overview')->assertOk();
        $response->assertJsonPath('data.financial.gross_collections_minor', 10000);
        $response->assertJsonPath('data.financial.refunds_minor', 2000);
        $response->assertJsonPath('data.financial.chargebacks_minor', 500);
        $response->assertJsonPath('data.financial.net_collections_minor', 7500);
        $response->assertJsonPath('data.financial.gateway_fees_minor', 300);
        $response->assertJsonPath('data.financial.recorded_net_settlements_minor', 9700);
        $response->assertJsonPath('data.financial.outstanding_invoices_minor', 4000);
        $response->assertJsonPath('data.financial.failed_payment_attempts', 1);
    }

    public function test_csv_export_is_queued_audited_and_date_bounded(): void
    {
        Queue::fake();
        $finance = $this->person('finance-administrator');
        $this->login($finance, true);

        $response = $this->postJson('/api/v1/admin/reports/exports', ['report_key' => 'transactions', 'reason' => 'Prepare finance month-end review'])->assertStatus(202);
        $id = $response->json('data.export.id');
        $this->assertDatabaseHas('reporting_exports', ['public_id' => $id, 'status' => 'queued', 'requested_by' => $finance->id]);
        $this->assertNotEmpty(DB::table('reporting_exports')->where('public_id', $id)->value('filters'));
        $this->assertDatabaseHas('audit_events', ['action' => 'report.export_requested', 'target_id' => $id, 'reason' => 'Prepare finance month-end review']);
        Queue::assertPushed(BuildReportExport::class);
    }

    public function test_csv_export_job_streams_rows_and_neutralizes_spreadsheet_formulas(): void
    {
        $buyer = $this->person('buyer', ['name' => '=2+2']);
        $finance = $this->person('finance-administrator');
        $account = DB::table('billing_accounts')->insertGetId(['owner_user_id' => $buyer->id, 'kind' => 'personal', 'currency' => 'PHP', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('billing_transactions')->insert(['account_id' => $account, 'provider' => 'paymongo', 'provider_transaction_ref' => 'pay_formula', 'transaction_type' => 'charge', 'currency' => 'PHP', 'gross_minor' => 10000, 'status' => 'confirmed', 'paid_at' => now(), 'created_at' => now()]);
        $disk = config('filesystems.default');
        Storage::fake($disk);
        $exportId = DB::table('reporting_exports')->insertGetId(['requested_by' => $finance->id, 'report_key' => 'transactions', 'filters' => json_encode(['from' => now()->subDay()->toIso8601String(), 'to' => now()->addDay()->toIso8601String()], JSON_THROW_ON_ERROR), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);

        (new BuildReportExport($exportId))->handle();

        $export = DB::table('reporting_exports')->where('id', $exportId)->first();
        $this->assertSame('completed', $export->status);
        $csv = Storage::disk($disk)->get($export->object_key);
        $this->assertStringContainsString("'=2+2", $csv);
        $this->assertStringContainsString('pay_formula', $csv);
        $this->assertNotNull($export->expires_at);
    }
}
