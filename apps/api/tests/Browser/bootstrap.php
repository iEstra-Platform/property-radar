<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Explicit development fixtures. This script cannot run against the normal application database.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local') || config('database.connections.pgsql.database') !== 'propertyradar_browser_test') {
    throw new LogicException('Browser fixtures require the isolated local browser-test database.');
}
DB::transaction(function () {
    $hash = Hash::make('Browser-fixture-password-123!');
    $rows = [];
    $people = [['owner', 'Browser owner fixture'], ['buyer', 'Browser buyer fixture'], ['partner', 'Browser partner fixture']];
    for ($i = 1; $i <= 30; $i++) {
        $people[] = ['pagination'.$i, 'Browser pagination fixture '.$i];
    }
    foreach ($people as [$key,$name]) {
        $rows[] = ['public_id' => strtolower((string) Str::ulid()), 'name' => $name, 'email' => $key.'@browser.example.test', 'password' => $hash, 'status' => 'active', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('users')->upsert($rows, ['email'], ['name', 'password', 'status', 'email_verified_at', 'updated_at']);
    $users = DB::table('users')->whereIn('email', array_column($rows, 'email'))->get(['id', 'email']);
    DB::table('users')->whereIn('id', $users->pluck('id'))->update(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'auth_version' => DB::raw('auth_version+1')]);
    $roles = DB::table('roles')->whereIn('key', ['platform-owner', 'buyer'])->pluck('id', 'key');
    $links = $users->map(fn ($user) => ['user_id' => $user->id, 'role_id' => $roles[$user->email === 'owner@browser.example.test' ? 'platform-owner' : 'buyer']])->all();
    DB::table('user_roles')->whereIn('user_id', $users->pluck('id'))->delete();
    DB::table('user_roles')->insert($links);
    DB::table('account_sessions')->whereIn('user_id', $users->pluck('id'))->update(['revoked_at' => now()]);
});
echo "Isolated browser fixtures initialized.\n";
