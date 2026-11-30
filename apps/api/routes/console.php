<?php

use App\Modules\Administration\Application\Audit;
use App\Modules\Catalog\Application\CatalogConfiguration;
use App\Modules\Catalog\Infrastructure\ExpireListings;
use App\Modules\Identity\Application\AccountSessions;
use App\Modules\Identity\Application\IdentityConfiguration;
use App\Modules\Identity\Application\OwnerProtection;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::command('horizon:snapshot')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('identity:configure', function () {
    app(IdentityConfiguration::class)->sync();
    $this->info('Missing roles and permissions installed; free entitlement configuration synchronized.');
});
Artisan::command('identity:bootstrap-owner {email} {--reason=}', function () {
    $reason = $this->option('reason');
    if (! is_string($reason) || mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
        $this->error('Supply an administrative reason (5–500 characters).');

        return 1;
    }

    return DB::transaction(function () use ($reason) {
        app(OwnerProtection::class)->lock();
        if (DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('roles.is_owner', true)->exists()) {
            $this->error('An owner already exists. Use authorized role administration.');

            return 1;
        }
        $user = User::query()->where('email', mb_strtolower($this->argument('email')))->where('status', 'active')->whereNotNull('email_verified_at')->lockForUpdate()->first();
        if (! $user) {
            $this->error('Register and verify an active account first.');

            return 1;
        }
        $role = DB::table('roles')->where('is_owner', true)->firstOrFail();
        DB::table('user_roles')->insertOrIgnore(['user_id' => $user->id, 'role_id' => $role->id]);
        app(AccountSessions::class)->revokeAll($user);
        app(Audit::class)->record(null, 'administration.owner_bootstrapped', 'user', $user->public_id, [], [], $reason);
        $this->info('Owner assigned. Sign in again and complete MFA before administration access.');

        return 0;
    });
});

Schedule::job(new ExpireListings)->everyFifteenMinutes()->withoutOverlapping();
Artisan::command('catalog:configure', function () {
    app(CatalogConfiguration::class)->sync();
    $this->info('Missing catalog definitions installed. Existing permission decisions preserved.');
});
