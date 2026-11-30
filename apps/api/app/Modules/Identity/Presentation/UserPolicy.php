<?php

namespace App\Modules\Identity\Presentation;

use App\Modules\Identity\Infrastructure\User;

final class UserPolicy
{
    public function view(User $actor, User $target): bool
    {
        return $actor->hasPermission('users.read');
    }

    public function manage(User $actor, User $target): bool
    {
        return $actor->isOwner() || $actor->assignmentRank() > $target->assignmentRank();
    }
}
