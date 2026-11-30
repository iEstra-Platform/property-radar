<?php

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Infrastructure\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AccountSessions
{
    public function start(User $user, Request $request): void
    {
        $request->session()->regenerate();
        $request->session()->put(['identity.version' => $user->auth_version, 'identity.started_at' => now()->getTimestamp(), 'identity.password_at' => now()->getTimestamp(), 'identity.mfa' => false]);
        DB::table('account_sessions')->insert(['public_id' => strtolower((string) Str::ulid()), 'user_id' => $user->id, 'session_hash' => hash('sha256', $request->session()->getId()), 'device' => mb_substr((string) $request->userAgent(), 0, 200), 'created_at' => now(), 'last_active_at' => now()]);
    }

    public function revokeAll(User $user): void
    {
        $user->forceFill(['auth_version' => $user->auth_version + 1, 'remember_token' => Str::random(60)])->save();
        DB::table('account_sessions')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $user->tokens()->delete();
    }

    public function end(Request $request): void
    {
        if ($request->hasSession()) {
            DB::table('account_sessions')->where('session_hash', hash('sha256', $request->session()->getId()))->whereNull('revoked_at')->update(['revoked_at' => now()]);
        }
        auth('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
