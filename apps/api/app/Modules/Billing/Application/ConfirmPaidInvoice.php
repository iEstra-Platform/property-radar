<?php

namespace App\Modules\Billing\Application;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Confirms an already authenticated payment within the caller's transaction. */
final class ConfirmPaidInvoice
{
    /** @param array<string, mixed> $attributes */
    public function handle(object $invoice, string $provider, string $paymentId, int $amount, string $currency, array $attributes, ?int $attemptId = null): void
    {
        if ($paymentId === '') {
            throw new RuntimeException('provider_payment_reference_missing');
        }
        if ($amount !== (int) $invoice->total_minor || $currency !== $invoice->currency) {
            throw new RuntimeException('amount_or_currency_mismatch');
        }
        if ($attemptId === null) {
            throw new RuntimeException('provider_checkout_attempt_missing');
        }
        $attempt = DB::table('billing_payment_attempts')->where('id', $attemptId)->where('invoice_id', $invoice->id)->where('provider', $provider)->lockForUpdate()->first();
        if (! $attempt || ! in_array($attempt->status, ['pending', 'paid'], true)) {
            throw new RuntimeException('provider_checkout_attempt_conflict');
        }
        if ($invoice->status === 'paid') {
            $recorded = DB::table('billing_transactions')->where('provider', $provider)->where('provider_transaction_ref', $paymentId)->where('invoice_id', $invoice->id)->where('transaction_type', 'charge')->where('gross_minor', $amount)->where('currency', $currency)->exists();
            if (! $recorded) {
                throw new RuntimeException('paid_invoice_payment_conflict');
            }

            return;
        }
        if ($invoice->status !== 'open') {
            throw new RuntimeException('invoice_not_open');
        }
        $sub = DB::table('billing_subscriptions')->where('id', $invoice->subscription_id)->lockForUpdate()->first();
        if (! $sub || $sub->status !== 'pending_activation' || (int) $sub->billing_account_id !== (int) $invoice->billing_account_id || (int) $sub->plan_version_id !== (int) $invoice->plan_version_id) {
            throw new RuntimeException('pending_subscription_not_found');
        }
        DB::table('billing_transactions')->insertOrIgnore(['account_id' => $invoice->billing_account_id, 'invoice_id' => $invoice->id, 'plan_version_id' => $invoice->plan_version_id, 'provider' => $provider, 'provider_transaction_ref' => $paymentId, 'transaction_type' => 'charge', 'method_metadata' => json_encode(['type' => $attributes['source']['type'] ?? 'unknown', 'brand' => $attributes['source']['brand'] ?? null], JSON_THROW_ON_ERROR), 'currency' => $currency, 'gross_minor' => $amount, 'gateway_fee_minor' => isset($attributes['fee']) ? (int) $attributes['fee'] : null, 'tax_minor' => isset($attributes['tax_amount']) ? (int) $attributes['tax_amount'] : null, 'settlement_minor' => isset($attributes['net_amount']) ? (int) $attributes['net_amount'] : null, 'status' => 'confirmed', 'paid_at' => isset($attributes['paid_at']) && is_numeric($attributes['paid_at']) ? now()->setTimestamp((int) $attributes['paid_at']) : now(), 'created_at' => now()]);
        $transaction = DB::table('billing_transactions')->where('provider', $provider)->where('provider_transaction_ref', $paymentId)->lockForUpdate()->first();
        if (! $transaction || (int) $transaction->invoice_id !== (int) $invoice->id || $transaction->transaction_type !== 'charge' || (int) $transaction->gross_minor !== $amount || $transaction->currency !== $currency) {
            throw new RuntimeException('provider_payment_reference_conflict');
        }
        DB::table('billing_ledger_entries')->insertOrIgnore([
            ['transaction_id' => $transaction->id, 'account_id' => $invoice->billing_account_id, 'entry_role' => 'payment_clearing', 'side' => 'debit', 'amount_minor' => $amount, 'currency' => $currency, 'created_at' => now()],
            ['transaction_id' => $transaction->id, 'account_id' => $invoice->billing_account_id, 'entry_role' => 'subscription_revenue', 'side' => 'credit', 'amount_minor' => $amount, 'currency' => $currency, 'created_at' => now()],
        ]);
        $version = DB::table('billing_plan_versions')->where('id', $invoice->plan_version_id)->firstOrFail();
        $periodEnd = $version->interval === 'year' ? now()->addYear() : now()->addMonth();
        // This checkout authorizes one payment only. A service-period end is not
        // consent to charge again; renewal_at stays empty until recurring billing
        // has an explicit, recorded consent flow.
        DB::table('billing_subscriptions')->where('id', $sub->id)->update(['status' => 'active', 'period_start' => now(), 'period_end' => $periodEnd, 'renewal_at' => null, 'provider' => $provider, 'updated_at' => now()]);
        DB::table('billing_subscription_history')->insert(['subscription_id' => $sub->id, 'from_status' => $sub->status, 'to_status' => 'active', 'reason' => 'One-time checkout payment confirmed by authenticated '.$provider.' event; automatic renewal not enabled.', 'created_at' => now()]);
        DB::table('billing_invoices')->where('id', $invoice->id)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
        DB::table('billing_payment_attempts')->where('id', $attemptId)->where('invoice_id', $invoice->id)->where('provider', $provider)->where('status', 'pending')->update(['status' => 'paid', 'updated_at' => now()]);
    }
}
