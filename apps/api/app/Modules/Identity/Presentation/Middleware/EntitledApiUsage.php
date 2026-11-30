<?php

namespace App\Modules\Identity\Presentation\Middleware;

use App\Modules\Identity\Domain\FeatureEntitlements;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EntitledApiUsage
{
    public function __construct(private FeatureEntitlements $features) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->features->consume($request->user(), 'api.requests.limit');

        return $next($request);
    }
}
