<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([['key' => 'reporting.read'], ['key' => 'reporting.export']]);
        $readId = DB::table('permissions')->where('key', 'reporting.read')->value('id');
        $exportId = DB::table('permissions')->where('key', 'reporting.export')->value('id');
        $readRoles = DB::table('roles')->whereIn('key', ['platform-owner', 'platform-administrator', 'finance-administrator'])->pluck('id');
        foreach ($readRoles as $roleId) {
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $readId]);
        }
        $exportRoles = DB::table('roles')->whereIn('key', ['platform-owner', 'finance-administrator'])->pluck('id');
        foreach ($exportRoles as $roleId) {
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $exportId]);
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('key', ['reporting.read', 'reporting.export'])->pluck('id');
        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }
    }
};
