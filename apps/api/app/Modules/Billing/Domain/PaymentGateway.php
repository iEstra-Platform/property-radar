<?php

namespace App\Modules\Billing\Domain;

interface PaymentGateway
{
    /** @param list<array{name:string,amount:int,currency:string,quantity:int}> $items
     * @return array<string,mixed> */
    public function createCheckout(array $items, string $reference, string $idempotencyKey): array;

    /** @return array<string,mixed> */
    public function refund(string $paymentReference, int $amountMinor, string $reason, string $idempotencyKey): array;

    public function verifyWebhook(string $rawBody, ?string $signature, string $environment): bool;
}
