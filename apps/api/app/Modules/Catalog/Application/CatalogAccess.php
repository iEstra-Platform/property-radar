<?php

namespace App\Modules\Catalog\Application;

use App\Modules\Identity\Application\PrivilegedAccess;
use App\Modules\Identity\Infrastructure\User;

final class CatalogAccess
{
    public static function authorize(User $actor, string $permission): void
    {
        PrivilegedAccess::authorize($actor, $permission);
    }
}
