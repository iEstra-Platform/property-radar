<?php

namespace Database\Seeders\Demo;

use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class IdentitySeeder
{
    public function __construct(private DemoGuard $guard) {}

    /** @return array<string,string> */
    public function create(string $batch, string $profile): array
    {
        $this->guard->assertSafe();
        if (! in_array($profile, ['small', 'standard'], true)) {
            throw new RuntimeException('Choose a valid demo profile.');
        }
        $personas = [
            'owner' => 'platform-owner', 'admin' => 'platform-administrator',
            'finance' => 'finance-administrator', 'reviewer' => 'content-administrator',
            'buyer' => 'buyer', 'investor' => 'buyer', 'broker' => 'broker',
            'developer' => 'developer', 'partner' => 'service-provider',
            'suspended' => 'buyer', 'unverified' => 'buyer',
        ];
        // Never create a fixture that would become the only platform owner:
        // owner protection would prevent its later selective removal.
        if (! DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('roles.is_owner', true)->exists()) {
            unset($personas['owner']);
        }
        $target = $profile === 'small' ? 15 : 100;
        for ($i = count($personas) + 1; $i <= $target; $i++) {
            $personas['buyer-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)] = 'buyer';
        }
        $roles = DB::table('roles')->whereIn('key', array_values(array_unique($personas)))->pluck('id', 'key');
        if ($roles->count() !== count(array_unique($personas))) {
            throw new RuntimeException('Required configured identity roles are missing.');
        }
        $namespace = DB::table('demo_seed_batches')->where('id', '<>', $batch)->exists() ? '+'.substr($batch, -8) : '';
        $emails = array_map(fn ($name) => $name.$namespace.'@demo.example.test', array_keys($personas));
        if (DB::table('users')->whereIn('email', $emails)->exists()) {
            throw new RuntimeException('A proposed demo email already exists; no account was overwritten.');
        }

        $credentials = [];
        foreach ($personas as $name => $role) {
            $email = $name.$namespace.'@demo.example.test';
            $password = 'Iestra-'.bin2hex(random_bytes(16)).'!aA1';
            $user = new User;
            $user->forceFill([
                'name' => 'Demo — '.Str::headline($name), 'email' => $email, 'password' => $password,
                'status' => $name === 'suspended' ? 'suspended' : 'active',
                'email_verified_at' => $name === 'unverified' ? null : now(),
            ]);
            $user->save();
            DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => $roles[$role]]);
            DB::table('demo_seed_records')->insert(['batch_id' => $batch, 'resource' => 'users', 'record_id' => $user->public_id, 'created_by_batch' => true]);
            $credentials[$email] = $password;
        }

        return $credentials;
    }
}
