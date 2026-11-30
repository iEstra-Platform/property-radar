<?php

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OwnerProtection
{
    public function lock(): void
    {
        DB::table('identity_locks')->where('id', 1)->lockForUpdate()->firstOrFail();
    }

    public function ensureRemovable(User $target): void
    {
        if ($target->isOwner() && ! DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->join('users', 'users.id', '=', 'user_roles.user_id')->where('roles.is_owner', true)->where('users.status', 'active')->where('users.id', '!=', $target->id)->exists()) {
            throw ValidationException::withMessages(['account' => ['The last active platform owner cannot be removed or disabled.']]);
        }
    }

    public function ensureNoActiveOwnedOrganizations(User $target): void
    {
        if (DB::table('organizations')->where('owner_id', $target->id)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['account' => ['Transfer ownership of active organizations first.']]);
        }
    }

    public function authorizeTarget(User $actor, User $target): void
    {
        abort_unless($actor->isOwner() || $actor->assignmentRank() > $target->assignmentRank(), 403);
    }
}
