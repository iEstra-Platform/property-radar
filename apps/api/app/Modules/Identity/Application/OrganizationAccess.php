<?php

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use stdClass;

final class OrganizationAccess
{
    public function get(User $user, string $id, string $permission = 'members.read', bool $lock = false): stdClass
    {
        $query = DB::table('organizations')->where('public_id', $id)->where('status', 'active');
        if ($lock) {
            $query->lockForUpdate();
        } $organization = $query->firstOrFail();
        $member = DB::table('organization_members')->where('organization_id', $organization->id)->where('user_id', $user->id)->first();
        abort_unless($member && ($organization->owner_id === $user->id || in_array($permission, config('identity.organization_roles.'.$member->role, []), true)), 404);

        $organization->permissions = $organization->owner_id === $user->id ? config('identity.organization_owner_permissions') : config('identity.organization_roles.'.$member->role, []);

        return $organization;
    }
}
