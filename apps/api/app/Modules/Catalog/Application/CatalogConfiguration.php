<?php

namespace App\Modules\Catalog\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CatalogConfiguration
{
    public function sync(): void
    {
        $keys = config('catalog.permissions');
        $existing = DB::table('permissions')->whereIn('key', $keys)->pluck('key')->all();
        $new = array_values(array_diff($keys, $existing));
        DB::table('permissions')->insertOrIgnore(array_map(fn ($key) => ['key' => $key], $keys));
        $permissions = DB::table('permissions')->whereIn('key', $new)->pluck('id');
        $roles = DB::table('roles')->whereIn('key', config('catalog.default_grants'))->pluck('id');
        $grants = [];
        foreach ($roles as $role) {
            foreach ($permissions as $permission) {
                $grants[] = ['role_id' => $role, 'permission_id' => $permission];
            }
        }
        if ($grants !== []) {
            DB::table('role_permissions')->insertOrIgnore($grants);
        }
        $types = [];
        foreach (config('catalog.types') as $key => $type) {
            $types[] = ['public_id' => strtolower((string) Str::ulid()), 'key' => $key, 'name' => $type[0], 'category' => $type[1], 'active' => true];
        }
        DB::table('property_types')->insertOrIgnore($types);
    }
}
