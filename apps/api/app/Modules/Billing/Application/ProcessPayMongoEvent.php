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
            $attemptId = DB::table('billing_payment_attempts')->where('invoice_id', $invoice->id)->where('provider', 'paymongo')->where('provider_checkout_ref', $session['id'] ?? null)->value('id');
            app(ConfirmPaidInvoice::class)->handle($invoice, 'paymongo', $providerPaymentId, $amount, $currency, $paymentAttrs, $attemptId);
            DB::table('billing_webhook_events')->where('id', $eventId)->update(['status' => 'processed', 'processed_at' => now(), 'failure_code' => null]);
        });
    }
}
