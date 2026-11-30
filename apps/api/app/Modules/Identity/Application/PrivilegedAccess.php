<?php

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Infrastructure\User;

final class PrivilegedAccess
{
    public static function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->status === 'active' && $actor->isPrivileged() && $actor->hasVerifiedEmail() && $actor->two_factor_confirmed_at && $actor->hasPermission($permission), 403);
    }
}
