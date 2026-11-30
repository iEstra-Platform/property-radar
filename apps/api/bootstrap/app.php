<?php

use App\Modules\Identity\Presentation\Middleware\Administrator;
use App\Modules\Identity\Presentation\Middleware\AuthenticatedSession;
use App\Modules\Identity\Presentation\Middleware\EntitledApiUsage;
use App\Modules\Identity\Presentation\Middleware\FirstPartySession;
use App\Modules\Identity\Presentation\Middleware\Permission;
use App\Modules\Identity\Presentation\Middleware\RecentAuthentication;
use App\Modules\Identity\Presentation\Middleware\VerifiedEmail;
use App\Support\Http\ApiResponse;
use App\Support\Http\RequestIdentifier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up', apiPrefix: 'api/v1')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestIdentifier::class);
        $middleware->statefulApi();
        $middleware->redirectGuestsTo('/login');
        $middleware->alias([
            'identity.session' => AuthenticatedSession::class,
            'permission' => Permission::class,
            'administrator' => Administrator::class,
            'recent-auth' => RecentAuthentication::class,
            'entitled-api' => EntitledApiUsage::class,
            'verified' => VerifiedEmail::class,
            'identity.first-party' => FirstPartySession::class,
        ]);
        $middleware->api(append: ['throttle:api']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $exception) {
            Log::error('Application error.', ['exception_type' => $exception::class]);

            return false;
        });
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            if ($exception instanceof ValidationException) {
                return ApiResponse::error('validation_error', 'The submitted data is invalid.', 422, $exception->errors());
            }
            if ($exception instanceof AuthenticationException) {
                return ApiResponse::error('unauthenticated', 'Authentication required.', 401);
            }
            if ($exception instanceof AuthorizationException) {
                return ApiResponse::error('forbidden', 'Access denied.', 403);
            }
            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
            $response = ApiResponse::error($status >= 500 ? 'server_error' : 'http_error', $status >= 500 ? 'Service temporarily unavailable.' : (Response::$statusTexts[$status] ?? 'Request failed.'), $status);
            if ($exception instanceof HttpExceptionInterface) {
                $response->headers->add($exception->getHeaders());
            }

            return $response;
        });
    })->create();
