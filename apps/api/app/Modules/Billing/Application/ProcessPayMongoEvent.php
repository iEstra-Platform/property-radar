<?php

namespace App\Modules\Billing\Application;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ProcessPayMongoEvent
{
    public function handle(int $eventId): void
    {
        DB::transaction(function () use ($eventId) {
            $event = DB::table('billing_webhook_events')->where('id', $eventId)->lockForUpdate()->first();
            if (! $event || in_array($event->status, ['processed', 'ignored'], true)) {
                return;
            }
            DB::table('billing_webhook_events')->where('id', $eventId)->increment('attempts');
            $payload = json_decode($event->payload, true) ?: [];
            if ($event->event_type !== 'checkout_session.payment.paid') {
                DB::table('billing_webhook_events')->where('id', $eventId)->update(['status' => 'ignored', 'processed_at' => now(), 'failure_code' => 'unsupported_event']);

                return;
            }
            $session = $payload['checkout_session'] ?? [];
            $attributes = $session['attributes'] ?? [];
            $reference = $attributes['reference_number'] ?? null;
            $payments = $attributes['payments'] ?? [];
            $payment = null;
            if (is_array($payments)) {
                foreach ($payments as $candidate) {
                    if (is_array($candidate) && data_get($candidate, 'attributes.status') === 'paid') {
                        $payment = $candidate;
                        break;
                    }
                }
            }
            if (! is_string($reference) || ! is_array($payment)) {
                throw new RuntimeException('missing_paid_payment_or_reference');
            }
            $invoice = DB::table('billing_invoices')->where('invoice_number', $reference)->lockForUpdate()->first();
            if (! $invoice) {
                throw new RuntimeException('invoice_not_found');
            }
            $paymentAttrs = $payment['attributes'] ?? [];
            $amount = filter_var($paymentAttrs['amount'] ?? null, FILTER_VALIDATE_INT);
            $currency = $paymentAttrs['currency'] ?? null;
            if ($amount !== (int) $invoice->total_minor) {
                throw new RuntimeException('amount_mismatch');
            }
            if ($currency !== $invoice->currency || $event->environment !== config('billing.environment')) {
                throw new RuntimeException('currency_or_environment_mismatch');
            }
            $providerPaymentId = $payment['id'] ?? null;
            if (! is_string($providerPaymentId) || $providerPaymentId === '') {
                throw new RuntimeException('provider_payment_reference_missing');
            }
            if ($invoice->status === 'paid') {
                // A second delivery is idempotent only for the payment already
                // recorded against this invoice. A different payment needs
                // reconciliation rather than being silently discarded.
                $recorded = DB::table('billing_transactions')->where('provider', 'paymongo')->where('provider_transaction_ref', $providerPaymentId)->where('invoice_id', $invoice->id)->where('transaction_type', 'charge')->where('gross_minor', $amount)->where('currency', $currency)->exists();
                if (! $recorded) {
                    throw new RuntimeException('paid_invoice_payment_conflict');
                }
                DB::table('billing_webhook_events')->where('id', $eventId)->update(['status' => 'processed', 'processed_at' => now(), 'failure_code' => null]);

                return;
            }
            DB::table('billing_transactions')->insertOrIgnore(['account_id' => $invoice->billing_account_id, 'invoice_id' => $invoice->id, 'plan_version_id' => $invoice->plan_version_id, 'provider' => 'paymongo', 'provider_transaction_ref' => $providerPaymentId, 'transaction_type' => 'charge', 'method_metadata' => json_encode(['type' => $paymentAttrs['source']['type'] ?? 'unknown', 'brand' => $paymentAttrs['source']['brand'] ?? null], JSON_THROW_ON_ERROR), 'currency' => $currency, 'gross_minor' => $amount, 'gateway_fee_minor' => isset($paymentAttrs['fee']) ? (int) $paymentAttrs['fee'] : null, 'tax_minor' => isset($paymentAttrs['tax_amount']) ? (int) $paymentAttrs['tax_amount'] : null, 'settlement_minor' => isset($paymentAttrs['net_amount']) ? (int) $paymentAttrs['net_amount'] : null, 'status' => 'confirmed', 'paid_at' => isset($paymentAttrs['paid_at']) && is_numeric($paymentAttrs['paid_at']) ? now()->setTimestamp((int) $paymentAttrs['paid_at']) : now(), 'created_at' => now()]);
            $transaction = DB::table('billing_transactions')->where('provider', 'paymongo')->where('provider_transaction_ref', $providerPaymentId)->lockForUpdate()->first();
            if (! $transaction || (int) $transaction->invoice_id !== (int) $invoice->id || $transaction->transaction_type !== 'charge' || (int) $transaction->gross_minor !== $amount) {
                throw new RuntimeException('provider_payment_reference_conflict');
            }
            $transactionId = (int) $transaction->id;
            if (! $transactionId) {
                throw new RuntimeException('transaction_not_persisted');
            }
            DB::table('billing_ledger_entries')->insertOrIgnore([
                ['transaction_id' => $transactionId, 'account_id' => $invoice->billing_account_id, 'entry_role' => 'payment_clearing', 'side' => 'debit', 'amount_minor' => $amount, 'currency' => $currency, 'created_at' => now()],
                ['transaction_id' => $transactionId, 'account_id' => $invoice->billing_account_id, 'entry_role' => 'subscription_revenue', 'side' => 'credit', 'amount_minor' => $amount, 'currency' => $currency, 'created_at' => now()],
            ]);
            $version = DB::table('billing_plan_versions')->where('id', $invoice->plan_version_id)->firstOrFail();
            $periodEnd = $version->interval === 'year' ? now()->addYear() : now()->addMonth();
            $sub = DB::table('billing_subscriptions')->where('id', $invoice->subscription_id)->lockForUpdate()->first();
            if (! $sub || $sub->status !== 'pending_activation') {
                throw new RuntimeException('pending_subscription_not_found');
            }
            $subId = (int) $sub->id;
            DB::table('billing_subscriptions')->where('id', $subId)->update(['status' => 'active', 'period_start' => now(), 'period_end' => $periodEnd, 'renewal_at' => $periodEnd, 'provider' => 'paymongo', 'updated_at' => now()]);
            DB::table('billing_subscription_history')->insert(['subscription_id' => $subId, 'from_status' => $sub->status, 'to_status' => 'active', 'reason' => 'One-time checkout payment confirmed by signed provider webhook; automatic renewal not enabled.', 'created_at' => now()]);
            DB::table('billing_invoices')->where('id', $invoice->id)->update(['subscription_id' => $subId, 'status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
            DB::table('billing_payment_attempts')->where('invoice_id', $invoice->id)->update(['status' => 'paid', 'updated_at' => now()]);
            DB::table('billing_webhook_events')->where('id', $eventId)->update(['status' => 'processed', 'processed_at' => now(), 'failure_code' => null]);
        });
    }
}
