<?php

namespace Tests\Concerns;

use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

trait InteractsWithIdentity
{
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        Auth::forgetGuards();

        return $response;
    }

    private function person(string $role = 'buyer', array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['password' => self::PASSWORD])->refresh();
        $roleId = DB::table('roles')->where('key', $role)->value('id');
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => $roleId]);

        return $user;
    }

    private function remember(TestResponse $response): TestResponse
    {
        $cookie = $response->getCookie(config('session.cookie'), false);
        if ($cookie) {
            $this->withUnencryptedCookie(config('session.cookie'), $cookie->getValue());
        }

        return $response;
    }

    private function login(User $user, bool $mfa = false): void
    {
        if ($mfa) {
            $user->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
        }
        $this->remember($this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]))->assertOk();
        if ($mfa) {
            $this->remember($this->postJson('/api/v1/auth/mfa/challenge', ['code' => (new Google2FA)->getCurrentOtp($user->two_factor_secret)]))->assertOk();
        }
    }
}
