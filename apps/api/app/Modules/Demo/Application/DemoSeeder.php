<?php

namespace App\Modules\Demo\Application;

use App\Modules\Identity\Application\OwnerProtection;
use App\Modules\Identity\Domain\SecurityAudit;
use Database\Seeders\Demo\GeographySeeder;
use Database\Seeders\Demo\IdentitySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class DemoSeeder
{
    public function __construct(private DemoGuard $guard, private IdentitySeeder $identity, private GeographySeeder $geography, private SecurityAudit $audit) {}

    /** @return array{id:string,count:int,reused:bool} */
    public function seed(string $profile, int $seed, ?string $targetBatchId = null): array
    {
        $this->guard->assertSafe();
        if (! in_array($profile, ['small', 'standard'], true) || $seed < 0 || $seed > 2147483647) {
            throw new RuntimeException('Choose small or standard and a seed between 0 and 2147483647.');
        }
        if (! DB::selectOne('SELECT pg_try_advisory_lock(73120) AS locked')->locked) {
            throw new RuntimeException('Another demo operation is running.');
        }
        try {
            $existing = $targetBatchId ? DB::table('demo_seed_batches')->where('id', $targetBatchId)->first() : null;
            if ($existing && $existing->status === 'completed' && $existing->profile === $profile && (int) $existing->random_seed === $seed) {
                return ['id' => $existing->id, 'count' => DB::table('demo_seed_records')->where('batch_id', $existing->id)->where('resource', 'users')->count(), 'reused' => true];
            }
            if (! $existing) {
                $existing = DB::table('demo_seed_batches')->whereIn('status', ['running', 'completed', 'partial'])->first();
            }
            if ($existing) {
                if ($existing->status === 'completed' && $existing->profile === $profile && (int) $existing->random_seed === $seed) {
                    DB::transaction(function () use ($existing) {
                        $this->geography->create($existing->id);
                        $counts = json_decode($existing->counts, true, 512, JSON_THROW_ON_ERROR);
                        $counts['shared_geography'] = DB::table('demo_seed_records')->where('batch_id', $existing->id)->whereIn('resource', ['geography_regions', 'geography_provinces', 'geography_cities'])->count();
                        DB::table('demo_seed_batches')->where('id', $existing->id)->update(['counts' => json_encode($counts, JSON_THROW_ON_ERROR)]);
                    });

                    return ['id' => $existing->id, 'count' => DB::table('demo_seed_records')->where('batch_id', $existing->id)->where('resource', 'users')->count(), 'reused' => true];
                }
                throw new RuntimeException('An existing demo batch must be reviewed before starting another.');
            }
            $batch = $targetBatchId ?? strtolower((string) Str::ulid());
            $path = storage_path('app/private/iestra-demo-'.$batch.'.json');
            if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0700, true) && ! is_dir(dirname($path))) {
                throw new RuntimeException('Could not create private demo credential directory.');
            }
            try {
                return DB::transaction(function () use ($batch, $profile, $seed, $path) {
                    app(OwnerProtection::class)->lock();
                    DB::table('demo_seed_batches')->insert(['id' => $batch, 'profile' => $profile, 'random_seed' => $seed, 'generator_version' => 'identity-1', 'reference_date' => now()->toDateString(), 'status' => 'running', 'counts' => '{}', 'started_at' => now()]);
                    $credentials = $this->identity->create($batch, $profile);
                    $this->geography->create($batch);
                    $previousMask = umask(0077);
                    try {
                        $file = fopen($path, 'x');
                    } finally {
                        umask($previousMask);
                    }
                    if (! $file) {
                        throw new RuntimeException('Could not create demo credentials file.');
                    }
                    try {
                        $contents = json_encode($credentials, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
                        if (! chmod($path, 0600) || fwrite($file, $contents) !== strlen($contents)) {
                            throw new RuntimeException('Could not protect or write demo credentials.');
                        }
                    } finally {
                        fclose($file);
                    }
                    $count = count($credentials);
                    DB::table('demo_seed_batches')->where('id', $batch)->update(['status' => 'completed', 'counts' => json_encode(['users' => $count, 'shared_geography' => 12], JSON_THROW_ON_ERROR), 'completed_at' => now()]);
                    $this->audit->record(null, 'demo.identity_seeded', 'demo_batch', $batch, [], [], 'Explicit local demo fixture generation');

                    return ['id' => $batch, 'count' => $count, 'reused' => false];
                });
            } catch (Throwable $error) {
                if (is_file($path)) {
                    unlink($path);
                }
                if ($targetBatchId === null) {
                    try {
                        DB::table('demo_seed_batches')->insert([
                            'id' => $batch, 'profile' => $profile, 'random_seed' => $seed,
                            'generator_version' => 'identity-1', 'reference_date' => now()->toDateString(),
                            'status' => 'failed', 'counts' => '{}', 'failure' => get_class($error),
                            'started_at' => now(), 'completed_at' => now(),
                        ]);
                    } catch (Throwable) {
                        // Preserve the original error if the database cannot record the failure.
                    }
                }
                throw $error;
            }
        } finally {
            DB::select('SELECT pg_advisory_unlock(73120)');
        }
    }
}
