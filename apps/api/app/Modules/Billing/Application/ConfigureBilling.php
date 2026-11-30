<?php

namespace App\Modules\Billing\Application;

use Illuminate\Support\Facades\DB;

final class ConfigureBilling
{
    public function handle(): void
    {
        DB::transaction(function () {
            $billingPermissions = ['billing.read', 'billing.plans.manage', 'billing.refunds.manage', 'billing.grants.manage', 'billing.reconciliation.read'];
            DB::table('permissions')->insertOrIgnore(array_map(fn ($key) => ['key' => $key], $billingPermissions));
            $permissionIds = DB::table('permissions')->whereIn('key', $billingPermissions)->pluck('id', 'key');
            foreach (['platform-owner' => $billingPermissions, 'platform-administrator' => ['billing.read'], 'finance-administrator' => $billingPermissions] as $roleKey => $keys) {
                $roleId = DB::table('roles')->where('key', $roleKey)->value('id');
                if ($roleId) {
                    DB::table('role_permissions')->insertOrIgnore(array_map(fn ($key) => ['role_id' => $roleId, 'permission_id' => $permissionIds[$key]], $keys));
                }
            }
            foreach (config('identity.free_entitlements') as $key => $item) {
                DB::table('billing_features')->updateOrInsert(['key' => $key], ['type' => $item['type'], 'period' => $item['period'], 'description' => $key, 'updated_at' => now()]);
            }
            foreach (config('billing.plans') as $code => $plan) {
                DB::table('billing_plans')->updateOrInsert(['code' => $code], ['name' => $plan['name'], 'status' => 'active', 'updated_at' => now()]);
                $planId = (int) DB::table('billing_plans')->where('code', $code)->value('id');
                foreach (['month' => $plan['monthly_minor'], 'year' => $plan['annual_minor']] as $interval => $amount) {
                    if (DB::table('billing_plan_versions')->where('plan_id', $planId)->where('interval', $interval)->whereNull('retired_at')->exists()) {
                        continue;
                    }
                    $version = (int) DB::table('billing_plan_versions')->where('plan_id', $planId)->max('version') + 1;
                    DB::table('billing_plan_versions')->insert(['plan_id' => $planId, 'version' => $version, 'currency' => 'PHP', 'interval' => $interval, 'amount_minor' => $amount, 'features' => json_encode($plan['features'], JSON_THROW_ON_ERROR), 'published_at' => now()]);
                }
            }
        });
    }
}
