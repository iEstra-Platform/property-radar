<?php

namespace App\Modules\Billing\Presentation;

use App\Modules\Billing\Domain\PaymentGateway;
use App\Modules\Billing\Infrastructure\ProcessBillingWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PayMongoWebhookController
{
    public function __invoke(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $raw = $request->getContent();
        abort_if(strlen($raw) > 1_048_576, 413);
        $decoded = json_decode($raw, true);
        abort_unless(is_array($decoded), 400);
        $envelope = $decoded['data'] ?? [];
        $session = $envelope['data'] ?? [];
        $live = $envelope['livemode'] ?? data_get($session, 'attributes.livemode');
        $environment = $live === true ? 'live' : ($live === false ? 'test' : 'unknown');
        abort_unless($gateway->verifyWebhook($raw, $request->header('Paymongo-Signature'), $environment), 401);
        $eventId = $envelope['id'] ?? $decoded['id'] ?? null;
        $type = $envelope['type'] ?? $envelope['attributes']['type'] ?? null;
        abort_unless(is_string($eventId) && strlen($eventId) <= 120 && is_string($type) && strlen($type) <= 120, 422);
        $safe = ['checkout_session' => ['id' => $session['id'] ?? null, 'attributes' => [
            'reference_number' => data_get($session, 'attributes.reference_number'),
            'livemode' => data_get($session, 'attributes.livemode'),
            'line_items' => $this->safeLineItems(data_get($session, 'attributes.line_items')),
            'payments' => $this->safePayments(data_get($session, 'attributes.payments')),
        ]]];
        $insertedId = DB::transaction(function () use ($eventId, $type, $environment, $safe) {
            $inserted = DB::table('billing_webhook_events')->insertOrIgnore(['provider' => 'paymongo', 'environment' => $environment, 'provider_event_id' => $eventId, 'event_type' => $type, 'payload' => json_encode($safe, JSON_THROW_ON_ERROR), 'status' => 'queued', 'received_at' => now()]);
            $row = DB::table('billing_webhook_events')->where('provider', 'paymongo')->where('environment', $environment)->where('provider_event_id', $eventId)->first();

            return [(int) $row->id, (string) $row->status, $inserted === 1];
        });
        if ($insertedId[2] && $insertedId[1] === 'queued' && $type === 'checkout_session.payment.paid') {
            ProcessBillingWebhook::dispatch((int) $insertedId[0])->afterCommit();
        }

        return response()->json(['received' => true]);
    }

    /** @return list<array{amount:mixed,currency:mixed,quantity:mixed}> */
    private function safeLineItems(mixed $items): array
    {
        $safe = [];
        if (! is_array($items)) {
            return $safe;
        }
        foreach ($items as $item) {
            if (is_array($item)) {
                $safe[] = ['amount' => $item['amount'] ?? null, 'currency' => $item['currency'] ?? null, 'quantity' => $item['quantity'] ?? null];
            }
        }

        return $safe;
    }

    /** @return list<array{id:mixed,attributes:array<string,mixed>}> */
    private function safePayments(mixed $items): array
    {
        $safe = [];
        if (! is_array($items)) {
            return $safe;
        }
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $safe[] = ['id' => $item['id'] ?? null, 'attributes' => ['amount' => data_get($item, 'attributes.amount'), 'currency' => data_get($item, 'attributes.currency'), 'status' => data_get($item, 'attributes.status'), 'fee' => data_get($item, 'attributes.fee'), 'tax_amount' => data_get($item, 'attributes.tax_amount'), 'net_amount' => data_get($item, 'attributes.net_amount'), 'paid_at' => data_get($item, 'attributes.paid_at'), 'source' => ['type' => data_get($item, 'attributes.source.type'), 'brand' => data_get($item, 'attributes.source.brand')]]];
        }

        return $safe;
    }
}
