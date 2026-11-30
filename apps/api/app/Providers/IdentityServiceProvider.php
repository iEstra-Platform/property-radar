<?php

namespace App\Providers;

use App\Modules\Billing\Infrastructure\BillingEntitlements;
use App\Modules\Identity\Domain\FeatureEntitlements;
use App\Modules\Identity\Infrastructure\User;
use App\Modules\Identity\Presentation\UserPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Passkeys;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Fortify::ignoreRoutes();
        Passkeys::ignoreRoutes();
        $this->app->bind(FeatureEntitlements::class, BillingEntitlements::class);
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::define('permission', fn (User $user, string $permission) => $user->hasPermission($permission));
        RateLimiter::for('authentication', fn (Request $request) => [Limit::perMinute(config('identity.auth_rate'))->by('auth-ip:'.$request->ip()), Limit::perMinute(config('identity.auth_rate'))->by('auth-identity:'.hash('sha256', is_string($request->input('email')) ? mb_strtolower($request->input('email')) : 'invalid-input'))]);
        RateLimiter::for('security', fn (Request $request) => Limit::perMinute(config('identity.auth_rate'))->by('security:'.($request->user()->public_id ?? $request->ip()).':'.$request->path()));
        VerifyEmail::createUrlUsing(function (User $user) {
            $path = URL::temporarySignedRoute('verification.verify', now()->addMinutes(config('auth.verification.expire', 60)), ['id' => $user->public_id, 'hash' => sha1($user->getEmailForVerification())], false);

            return config('app.url').'/verify-email?verification_url='.urlencode($path);
        });
        ResetPassword::createUrlUsing(fn (User $user, string $token) => config('app.url').'/reset-password?token='.urlencode($token).'&email='.urlencode($user->email));
    }
}
