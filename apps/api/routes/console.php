<?php

use App\Modules\Administration\Application\Audit;
use App\Modules\Billing\Application\ConfigureBilling;
use App\Modules\Catalog\Application\CatalogConfiguration;
use App\Modules\Catalog\Infrastructure\ExpireListings;
use App\Modules\Demo\Application\DemoPurge;
use App\Modules\Demo\Application\DemoSeeder;
use App\Modules\Demo\Application\DemoTargetGuard;
use App\Modules\Identity\Application\AccountSessions;
use App\Modules\Identity\Application\IdentityConfiguration;
use App\Modules\Identity\Application\OwnerProtection;
use App\Modules\Identity\Infrastructure\User;
use App\Modules\Ingestion\Infrastructure\CollectSourceRun;
use App\Modules\Intelligence\Infrastructure\RefreshMarketSummaries;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

Artisan::command('iestra:demo:seed {--profile=} {--seed=}', function () {
    try {
        $profile = $this->option('profile') ?? config('demo.profile');
        $seed = $this->option('seed') ?? config('demo.seed');
        if (! is_string($profile) || ! is_numeric($seed) || ! ctype_digit((string) $seed) || (float) $seed > 2147483647) {
            throw new RuntimeException('Choose a valid profile and non-negative integer seed.');
        }
        $result = app(DemoSeeder::class)->seed($profile, (int) $seed);
        $this->info(($result['reused'] ? 'Existing' : 'Created').' identity-only demo batch '.$result['id'].' with '.$result['count'].' users. Other domains are not yet seeded.');
        $this->line('Retrieve credentials with php artisan iestra:demo:accounts. Administrator MFA remains required.');

        return 0;
    } catch (Throwable $error) {
        $this->error($error instanceof QueryException ? 'The database operation failed; details are withheld.' : $error->getMessage());

        return 1;
    }
});

Artisan::command('iestra:demo:status', function () {
    try {
        app(DemoTargetGuard::class)->assertSafe();
        $rows = DB::table('demo_seed_batches')->orderByDesc('started_at')->limit(20)->get(['id', 'profile', 'random_seed', 'status', 'counts', 'started_at', 'completed_at']);
        $this->table(['Batch', 'Profile', 'Seed', 'Status', 'Counts', 'Started', 'Completed'], $rows->map(fn ($row) => (array) $row)->all());

        return 0;
    } catch (Throwable $error) {
        $this->error($error instanceof QueryException ? 'The database operation failed; details are withheld.' : $error->getMessage());

        return 1;
    }
});

Artisan::command('iestra:demo:accounts', function () {
    try {
        app(DemoTargetGuard::class)->assertSafe();
        $batch = DB::table('demo_seed_batches')->whereIn('status', ['completed', 'partial'])->orderByDesc('started_at')->value('id');
        if (! is_string($batch)) {
            throw new RuntimeException('No completed demo batch exists.');
        }
        $path = storage_path('app/private/iestra-demo-'.$batch.'.json');
        if (! is_file($path)) {
            throw new RuntimeException('The private credentials file is unavailable.');
        }
        $accounts = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $emails = DB::table('users')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'users')->whereNull('removed_at')->select('record_id'))->pluck('email')->all();
        $this->warn('Demo credentials are sensitive. Administrator MFA enrollment is required.');
        foreach ($accounts as $email => $password) {
            if (in_array($email, $emails, true)) {
                $this->line($email.'  '.$password);
            }
        }

        return 0;
    } catch (Throwable $error) {
        $this->error($error instanceof QueryException ? 'The database operation failed; details are withheld.' : $error->getMessage());

        return 1;
    }
});

Artisan::command('iestra:demo:purge {--dry-run} {--confirm}', function () {
    try {
        $dry = (bool) $this->option('dry-run');
        if (! $dry && ! $this->option('confirm')) {
            throw new RuntimeException('Use --dry-run to preview, or --confirm to remove eligible demo records.');
        }
        $result = app(DemoPurge::class)->run($dry);
        $this->info(($dry ? 'Preview for ' : 'Cleanup of ').$result['batch'].': '.$result['eligible'].' eligible users; '.$result['blocked'].' preserved because of references or owner protection.');
        $this->line('Immutable audit events remain. Credential files are removed after complete cleanup and retained if records are blocked.');

        return 0;
    } catch (Throwable $error) {
        $this->error($error instanceof QueryException ? 'The database operation failed; details are withheld.' : $error->getMessage());

        return 1;
    }
});

Artisan::command('billing:configure', function () {
    app(ConfigureBilling::class)->handle();
    $this->info('Billing plan and feature configuration synchronized. Published price versions were preserved.');
});

Schedule::call(function () {
    DB::table('billing_subscriptions')->where('status', 'scheduled_cancellation')->whereNotNull('cancel_at')->where('cancel_at', '<=', now())->update(['status' => 'cancelled', 'updated_at' => now()]);
    DB::table('billing_subscriptions')->whereIn('status', ['active', 'past_due'])->whereNotNull('period_end')->where('period_end', '<=', now())->where(fn ($query) => $query->whereNull('grace_ends_at')->orWhere('grace_ends_at', '<=', now()))->update(['status' => 'expired', 'updated_at' => now()]);
})->name('billing-subscription-expiry')->hourly()->withoutOverlapping();

Schedule::command('horizon:snapshot')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('identity:configure', function () {
    app(IdentityConfiguration::class)->sync();
    $this->info('Missing roles and permissions installed; free entitlement configuration synchronized.');
});
Artisan::command('identity:bootstrap-owner {email} {--reason=}', function () {
    $reason = $this->option('reason');
    if (! is_string($reason) || mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
        $this->error('Supply an administrative reason (5–500 characters).');

        return 1;
    }

    return DB::transaction(function () use ($reason) {
        app(OwnerProtection::class)->lock();
        if (DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('roles.is_owner', true)->exists()) {
            $this->error('An owner already exists. Use authorized role administration.');

            return 1;
        }
        $user = User::query()->where('email', mb_strtolower($this->argument('email')))->where('status', 'active')->whereNotNull('email_verified_at')->lockForUpdate()->first();
        if (! $user) {
            $this->error('Register and verify an active account first.');

            return 1;
        }
        $role = DB::table('roles')->where('is_owner', true)->firstOrFail();
        DB::table('user_roles')->insertOrIgnore(['user_id' => $user->id, 'role_id' => $role->id]);
        app(AccountSessions::class)->revokeAll($user);
        app(Audit::class)->record(null, 'administration.owner_bootstrapped', 'user', $user->public_id, [], [], $reason);
        $this->info('Owner assigned. Sign in again and complete MFA before administration access.');

        return 0;
    });
});

Schedule::job(new ExpireListings)->everyFifteenMinutes()->withoutOverlapping();
Schedule::job(new RefreshMarketSummaries)->dailyAt('00:20')->withoutOverlapping();
Schedule::call(function () {
    $expired = DB::table('reporting_exports')->where('status', 'completed')->where('expires_at', '<=', now())->orderBy('id')->limit(500)->get(['id', 'object_key']);
    if ($expired->isEmpty()) {
        return;
    }
    $disk = Storage::disk(config('filesystems.default'));
    $keys = $expired->pluck('object_key')->filter()->values()->all();
    if ($keys !== [] && $disk->delete($keys) === false) {
        throw new RuntimeException('Unable to delete expired report export objects.');
    }
    DB::table('reporting_exports')->whereIn('id', $expired->pluck('id'))->update(['status' => 'expired', 'object_key' => null, 'updated_at' => now()]);
})->name('report-export-expiry')->daily()->withoutOverlapping();
Schedule::call(function () {
    DB::transaction(function () {
        $sources = DB::table('ingestion_sources')->where('enabled', true)->where('reuse_permission_status', 'authorized')->whereNotNull('permission_reviewed_at')->whereNull('paused_at')->where(fn ($query) => $query->whereNull('next_run_at')->orWhere('next_run_at', '<=', now()))->where(fn ($query) => $query->whereNull('circuit_open_until')->orWhere('circuit_open_until', '<=', now()))->orderBy('next_run_at')->orderBy('id')->limit(50)->lockForUpdate()->get();
        foreach ($sources as $source) {
            $runId = DB::table('ingestion_runs')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'source_id' => $source->id, 'status' => 'queued', 'trigger_type' => 'schedule', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ingestion_sources')->where('id', $source->id)->update(['next_run_at' => now()->addMinutes($source->collection_frequency_minutes), 'updated_at' => now()]);
            CollectSourceRun::dispatch($runId);
        }
    });
})->name('ingestion-source-scheduler')->everyMinute()->withoutOverlapping();
Artisan::command('catalog:configure', function () {
    app(CatalogConfiguration::class)->sync();
    $this->info('Missing catalog definitions installed. Existing permission decisions preserved.');
});
