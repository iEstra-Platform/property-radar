<?php

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class UserAdministration
{
    public function __construct(private SecurityAudit $audit, private OwnerProtection $owners, private AccountSessions $sessions) {}

    public function status(User $actor, User $target, string $status, string $reason): void
    {
        DB::transaction(function () use ($actor, $target, $status, $reason) {
            $this->owners->lock();
            $locked = User::query()->lockForUpdate()->findOrFail($target->id);
            Gate::authorize('manage', $locked);
            if ($status !== 'active') {
                $this->owners->ensureRemovable($locked);
                $this->owners->ensureNoActiveOwnedOrganizations($locked);
            }
            $before = $locked->status;
            $locked->forceFill(['status' => $status])->save();
            $this->sessions->revokeAll($locked);
            $this->audit->record($actor, 'administration.user_status_changed', 'user', $locked->public_id, ['status' => $before], ['status' => $status], $reason);
        });
    }

    public function sessions(User $actor, User $target, string $reason): void
    {
        DB::transaction(function () use ($actor, $target, $reason) {
            $this->owners->lock();
            $locked = User::query()->lockForUpdate()->findOrFail($target->id);
            Gate::authorize('manage', $locked);
            $this->sessions->revokeAll($locked);
            $this->audit->record($actor, 'administration.sessions_revoked', 'user', $locked->public_id, [], [], $reason);
        });
    }

    /** @param list<string> $publicIds */
    public function roles(User $actor, User $target, array $publicIds, string $reason): void
    {
        DB::transaction(function () use ($actor, $target, $publicIds, $reason) {
            $this->owners->lock();
            $locked = User::query()->lockForUpdate()->findOrFail($target->id);
            Gate::authorize('manage', $locked);
            $roles = DB::table('roles')->whereIn('public_id', $publicIds)->limit(30)->get();
            if ($roles->count() !== count(array_unique($publicIds))) {
                throw ValidationException::withMessages(['role_ids' => ['Select valid roles.']]);
            }
            $rank = $actor->assignmentRank();
            if (! $actor->isOwner() && $roles->contains(fn ($role) => $role->is_owner || $role->assignment_rank >= $rank)) {
                abort(403);
            }
            if ($locked->isOwner() && ! $roles->contains('is_owner', true)) {
                $this->owners->ensureRemovable($locked);
            }
            $before = DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('user_id', $locked->id)->pluck('roles.public_id')->all();
            DB::table('user_roles')->where('user_id', $locked->id)->delete();
            DB::table('user_roles')->insert($roles->map(fn ($role) => ['user_id' => $locked->id, 'role_id' => $role->id])->all());
            $this->sessions->revokeAll($locked);
            $this->audit->record($actor, 'administration.roles_assigned', 'user', $locked->public_id, ['role_ids' => $before], ['role_ids' => $publicIds], $reason);
        });
    }

    public function canManageRole(User $actor, \stdClass $role): bool
    {
        return $actor->hasPermission('roles.manage') && ! $role->is_owner && $role->privileged && ($actor->isOwner() || $role->assignment_rank < $actor->assignmentRank());
    }

    /** @param list<string> $permissionKeys */
    public function permissions(User $actor, string $id, array $permissionKeys, string $name, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $permissionKeys, $name, $reason) {
            $this->owners->lock();
            $role = DB::table('roles')->where('public_id', $id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canManageRole($actor, $role), 403);
            $permissions = DB::table('permissions')->whereIn('key', $permissionKeys)->limit(100)->get();
            if ($permissions->count() !== count(array_unique($permissionKeys))) {
                throw ValidationException::withMessages(['permissions' => ['Select valid permissions.']]);
            }
            $owned = DB::table('user_roles')->join('role_permissions', 'role_permissions.role_id', '=', 'user_roles.role_id')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')->where('user_id', $actor->id)->distinct()->pluck('permissions.key')->all();
            abort_unless(array_diff($permissionKeys, $owned) === [], 403);
            $before = DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')->where('role_id', $role->id)->pluck('permissions.key')->all();
            DB::table('roles')->where('id', $role->id)->update(['name' => $name, 'updated_at' => now()]);
            DB::table('role_permissions')->where('role_id', $role->id)->delete();
            $rows = $permissions->map(fn ($permission) => ['role_id' => $role->id, 'permission_id' => $permission->id])->all();
            if ($rows !== []) {
                DB::table('role_permissions')->insert($rows);
            }
            // Permission checks query the database on every request, so revocations take effect immediately.
            $this->audit->record($actor, 'administration.role_permissions_updated', 'role', $id, ['name' => $role->name, 'permissions' => $before], ['name' => $name, 'permissions' => $permissionKeys], $reason);
        });
    }
}
