<?php

namespace App\Modules\Identity\Presentation\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class Administrator
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()->isPrivileged() && $request->user()->two_factor_confirmed_at && $request->session()->get('identity.mfa') && $request->user()->hasPermission('admin.access'), 403);

        return $next($request);
    }
}
