<?php

namespace App\Modules\Billing\Infrastructure;

use App\Modules\Billing\Domain\PaymentGateway;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class PayMongoGateway implements PaymentGateway
{
    /** @param list<array{name:string,amount:int,currency:string,quantity:int}> $items
     * @return array<string,mixed> */
    public function createCheckout(array $items, string $reference, string $idempotencyKey): array
    {
        $secret = config('billing.secret_key');
        abort_unless(is_string($secret) && $secret !== '', 503, 'Billing is not configured.');
        abort_unless(config('billing.payment_method_types') !== [], 503, 'No merchant-enabled payment methods are configured.');
        abort_unless(str_starts_with($secret, config('billing.environment') === 'live' ? 'sk_live_' : 'sk_test_'), 503, 'Payment credentials do not match the configured environment.');

        $response = Http::withBasicAuth($secret, '')->acceptJson()->asJson()->withHeaders(['Idempotency-Key' => $idempotencyKey])->timeout(12)->post(config('billing.api_base').'/v2/checkout_sessions', ['data' => ['attributes' => [
            'line_items' => $items,
            'payment_method_types' => config('billing.payment_method_types'),
            'success_url' => config('billing.checkout_success_url'),
            'cancel_url' => config('billing.checkout_cancel_url'),
            'reference_number' => $reference,
        ]]]);
        abort_unless($response->successful(), 502, 'Payment provider could not create checkout.');
        $data = $response->json('data');
        if (! is_array($data) || ! is_string($data['id'] ?? null) || ! is_string($data['attributes']['checkout_url'] ?? null)) {
            throw new RuntimeException('PayMongo returned an incomplete checkout response.');
        }

        return ['id' => $data['id'], 'url' => $data['attributes']['checkout_url'], 'attributes' => $data['attributes']];
    }

    public function refund(string $paymentReference, int $amountMinor, string $reason, string $idempotencyKey): array
    {
        $secret = config('billing.secret_key');
        abort_unless(is_string($secret) && $secret !== '', 503);
        $mappedReason = in_array($reason, ['duplicate', 'fraudulent'], true) ? $reason : 'others';
        $response = Http::withBasicAuth($secret, '')->acceptJson()->asJson()->withHeaders(['Idempotency-Key' => $idempotencyKey])->timeout(12)->post(config('billing.api_base').'/v1/refunds', ['data' => ['attributes' => ['payment_id' => $paymentReference, 'amount' => $amountMinor, 'reason' => $mappedReason, 'notes' => mb_substr($reason, 0, 240)]]]);
        abort_unless($response->successful(), 502, 'Payment provider could not accept the refund request.');

        return $response->json('data', []);
    }

    public function verifyWebhook(string $rawBody, ?string $signature, string $environment): bool
    {
        if (! $signature || ! in_array($environment, ['test', 'live'], true)) {
            return false;
        }
        $parts = [];
        foreach (explode(',', $signature) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }
        $timestamp = $parts['t'] ?? '';
        $provided = $parts[$environment === 'test' ? 'te' : 'li'] ?? '';
        $secret = config('billing.webhook_secrets.'.$environment);
        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > config('billing.webhook_tolerance_seconds') || ! is_string($secret) || $secret === '' || $provided === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        return hash_equals($expected, $provided);
    }
}
