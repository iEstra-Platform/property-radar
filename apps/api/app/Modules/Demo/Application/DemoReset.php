<?php

namespace App\Modules\Demo\Application;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DemoReset
{
    public function __construct(private DemoGuard $guard, private DemoPurge $purge, private DemoSeeder $seeder) {}

    /** @return array{id:string,count:int,reused:bool} */
    public function run(string $profile, int $seed): array
    {
        $this->guard->assertSafe();
        if (! in_array($profile, ['small', 'standard'], true) || $seed < 0 || $seed > 2147483647) {
            throw new RuntimeException('Choose small or standard and a seed between 0 and 2147483647.');
        }
        if (! DB::selectOne('SELECT pg_try_advisory_lock(73120) AS locked')->locked) {
            throw new RuntimeException('Another demo operation is running.');
        }
        try {
            if (! DB::table('demo_seed_batches')->whereIn('status', ['completed', 'partial'])->exists()) {
                return $this->seeder->seed($profile, $seed);
            }
            $preview = $this->purge->run(true);
            if ($preview['blocked'] !== 0) {
                throw new RuntimeException('Reset refused: the batch contains records that cannot be safely removed.');
            }
            $result = $this->purge->run(false);
            if ($result['blocked'] !== 0) {
                throw new RuntimeException('Cleanup was partial; reset stopped without generating a new batch.');
            }

            try {
                return $this->seeder->seed($profile, $seed);
            } catch (\Throwable $error) {
                throw new RuntimeException('Cleanup completed, but regeneration failed. Review demo status before retrying.', previous: $error);
            }
        } finally {
            DB::select('SELECT pg_advisory_unlock(73120)');
        }
    }
}
