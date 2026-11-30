<?php

namespace App\Modules\Identity\Presentation\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class FirstPartySession
{
    public function handle(Request $request, Closure $next): Response
    {
        // Sanctum installs session and CSRF middleware for configured first-party origins.
        // Reject stateless calls before credential, account or mail mutations take place.
        abort_unless($request->hasSession(), 419);

        return $next($request);
    }
}
