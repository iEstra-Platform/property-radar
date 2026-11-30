<?php

namespace App\Modules\Identity\Presentation\Middleware;

use App\Modules\Identity\Application\AccountSessions;
use App\Modules\Identity\Infrastructure\User;
use App\Support\Http\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticatedSession
{
    public function handle(Request $request, Closure $next, string $level = 'complete'): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $request->bearerToken() || ! $request->hasSession()) {
            return ApiResponse::error('unauthenticated', 'Sign in to continue.', 401);
        }
        if ($user->status !== 'active' || (int) $request->session()->get('identity.version') !== $user->auth_version || now()->getTimestamp() - (int) $request->session()->get('identity.started_at') > config('identity.session_absolute_minutes') * 60) {
            app(AccountSessions::class)->end($request);

            return ApiResponse::error('session_expired', 'Sign in again.', 401);
        }
        $hash = hash('sha256', $request->session()->getId());
        $session = DB::table('account_sessions')->where('user_id', $user->id)->where('session_hash', $hash)->whereNull('revoked_at')->first();
        if (! $session) {
            app(AccountSessions::class)->end($request);

            return ApiResponse::error('session_expired', 'Sign in again.', 401);
        }
        if ($session->last_active_at < now()->subMinute()->toDateTimeString()) {
            DB::table('account_sessions')->where('id', $session->id)->update(['last_active_at' => now()]);
        }
        if ($level === 'complete' && ($user->two_factor_confirmed_at || $user->isPrivileged()) && ! $request->session()->get('identity.mfa')) {
            return ApiResponse::error($user->two_factor_confirmed_at ? 'mfa_required' : 'mfa_enrollment_required', 'Complete multi-factor authentication.', 403);
        }

        return $next($request);
    }
}
