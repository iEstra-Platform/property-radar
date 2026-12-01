<?php

namespace App\Providers;

use App\Modules\Administration\Application\Audit;
use App\Modules\Billing\Domain\PaymentGateway;
use App\Modules\Billing\Infrastructure\PayMongoGateway;
use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Demo\Application\DemoTargetGuard;
use App\Modules\Identity\Domain\SecurityAudit;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SecurityAudit::class, Audit::class);
        $this->app->bind(DemoGuard::class, DemoTargetGuard::class);
        $this->app->bind(PaymentGateway::class, PayMongoGateway::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading();
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(config('api.rate_limit'))->by($request->ip() ?? 'unknown'));
        RateLimiter::for('intelligence', fn (Request $request) => Limit::perMinute(10)->by('intelligence:'.($request->ip() ?? 'unknown')));
    }
}
