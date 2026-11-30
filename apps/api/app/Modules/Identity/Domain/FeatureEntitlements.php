<?php

namespace App\Modules\Identity\Domain;

use App\Modules\Identity\Infrastructure\User;

interface FeatureEntitlements
{
    /** @return list<array<string,mixed>> */
    public function forUser(User $user): array;

    public function allows(User $user, string $key): bool;

    public function ensureWithin(User $user, string $key, int $quantity): void;

    public function consume(User $user, string $key, int $quantity = 1): void;

    public function minimumInterval(User $user, string $key): int;
}
