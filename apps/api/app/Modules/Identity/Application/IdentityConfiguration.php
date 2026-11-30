<?php

namespace App\Modules\Identity\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class IdentityConfiguration
{
    public function sync(): void
    {
        DB::transaction(function () {
            $keys = config('identity.permissions');
            DB::table('permissions')->insertOrIgnore(array_map(fn ($key) => ['key' => $key], $keys));
            $permissions = DB::table('permissions')->whereIn('key', $keys)->pluck('id', 'key');
            $definitions = config('identity.roles');
            $existing = DB::table('roles')->whereIn('key', array_keys($definitions))->pluck('key')->all();
            $missing = array_diff_key($definitions, array_flip($existing));
            $roleRows = [];
            foreach ($missing as $key => $definition) {
                $roleRows[] = ['key' => $key, 'public_id' => strtolower((string) Str::ulid()), 'name' => $definition['name'], 'assignment_rank' => $definition['rank'], 'privileged' => $definition['privileged'], 'is_owner' => $definition['owner'] ?? false, 'created_at' => now(), 'updated_at' => now()];
            }
            if ($roleRows !== []) {
                DB::table('roles')->insert($roleRows);
            }
            $roles = DB::table('roles')->whereIn('key', array_keys($missing))->pluck('id', 'key');
            $links = [];
            foreach ($missing as $key => $definition) {
                $grants = $definition['permissions'] === ['*'] ? $keys : $definition['permissions'];
                foreach ($grants as $grant) {
                    $links[] = ['role_id' => $roles[$key], 'permission_id' => $permissions[$grant]];
                }
            }
            if ($links !== []) {
                DB::table('role_permissions')->insertOrIgnore($links);
            }
            $features = [];
            foreach (config('identity.free_entitlements') as $key => $definition) {
                abort_unless((int) $definition['value'] >= 0, 422);
                $features[] = ['key' => $key, 'type' => $definition['type'], 'free_value' => (int) $definition['value'], 'period' => $definition['period'], 'created_at' => now(), 'updated_at' => now()];
            }
            if ($features !== []) {
                DB::table('feature_entitlements')->upsert($features, ['key'], ['type', 'free_value', 'period', 'updated_at']);
            }
        });
    }
}
