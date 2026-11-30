<?php

namespace App\Modules\Identity\Domain;

use App\Modules\Identity\Infrastructure\User;

interface SecurityAudit
{
    /** @param array<string,mixed> $before
     * @param array<string,mixed> $after */
    public function record(?User $actor, string $action, string $type, string $target, array $before = [], array $after = [], ?string $reason = null): void;
}
