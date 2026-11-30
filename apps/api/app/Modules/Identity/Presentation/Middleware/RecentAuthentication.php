<?php

namespace App\Modules\Identity\Presentation\Middleware;

use App\Support\Http\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RecentAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $cutoff = now()->getTimestamp() - config('identity.recent_auth_seconds');
        if ((int) $request->session()->get('identity.password_at') < $cutoff || ($request->user()->isPrivileged() && (int) $request->session()->get('identity.mfa_at') < $cutoff)) {
            return ApiResponse::error('recent_auth_required', 'Confirm your password and authentication code again.', 403);
        }

        return $next($request);
    }
}
