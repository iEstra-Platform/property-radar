<?php

namespace App\Modules\Identity\Presentation\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class Permission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        Gate::authorize('permission', $permission);

        return $next($request);
    }
}
