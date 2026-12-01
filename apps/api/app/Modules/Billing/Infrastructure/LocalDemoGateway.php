<?php

namespace App\Modules\Billing\Infrastructure;

use App\Modules\Billing\Domain\PaymentGateway;
use App\Modules\Demo\Application\DemoGuard;
use RuntimeException;

/** A local-only gateway; no payment network or card information is involved. */
final class LocalDemoGateway implements PaymentGateway
{
    public function __construct(private DemoGuard $guard) {}

    public function createCheckout(array $items, string $reference, string $idempotencyKey): array
    {
        $this->assertAvailable();

        return ['id' => 'demo_'.$idempotencyKey, 'url' => '/pricing'];
    }

    public function refund(string $paymentReference, int $amountMinor, string $reason, string $idempotencyKey): array
    {
        throw new RuntimeException('demo_refunds_not_supported');
    }

    public function verifyWebhook(string $rawBody, ?string $signature, string $environment): bool
    {
        $this->assertAvailable();
        $key = config('app.key');

        return $environment === 'test' && is_string($key) && $key !== '' && is_string($signature)
            && hash_equals(hash_hmac('sha256', 'iestra-demo-payment:'.$rawBody, $key), $signature);
    }

    public function sign(string $rawBody): string
    {
        $this->assertAvailable();
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('A local application key is required.');
        }

        return hash_hmac('sha256', 'iestra-demo-payment:'.$rawBody, $key);
    }

    public function assertAvailable(): void
    {
        $this->guard->assertSafe();
        if (config('demo.payment_enabled') !== true || config('billing.environment') !== 'test') {
            throw new RuntimeException('The local demo payment simulator is disabled.');
        }
    }
}
