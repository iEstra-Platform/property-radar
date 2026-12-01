<?php

namespace App\Modules\Demo\Application;

use App\Modules\Identity\Application\PrivilegedAccess;
use App\Modules\Identity\Infrastructure\User;
use Database\Seeders\Demo\BillingSeeder;
use Database\Seeders\Demo\CatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Retire a registered batch without deleting history, then create a distinct replacement batch. */
final class ResetDemoBatch
{
    public function __construct(
        private DemoGuard $guard,
        private RetireDemoBatch $retirement,
        private DemoSeeder $identity,
        private CatalogSeeder $catalog,
        private BillingSeeder $billing,
        private DemoOperationJournal $journal,
    ) {}

    /** @return array<string,mixed> */
    public function run(User $actor, string $profile, int $seed, bool $dryRun): array
    {
        $this->guard->assertSafe();
        if (! in_array($profile, ['small', 'standard'], true) || $seed < 0 || $seed > 2147483647) {
            throw new RuntimeException('Choose small or standard and a seed between 0 and 2147483647.');
        }
        PrivilegedAccess::authorize($actor, 'catalog.manage');
        PrivilegedAccess::authorize($actor, 'condo.manage');
        PrivilegedAccess::authorize($actor, 'billing.grants.manage');
        if (! DB::selectOne('SELECT pg_try_advisory_lock(73120) AS locked')->locked) {
            throw new RuntimeException('Another demo operation is running.');
        }

        try {
            $pending = DB::table('demo_retirement_operations')
                ->whereNotNull('target_profile')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('demo_retirement_operation_events as e')->whereColumn('e.operation_id', 'demo_retirement_operations.id')->where('e.event', 'reset_completed'))
                ->orderByDesc('created_at')->first();
            if ($pending && ((int) $pending->actor_id !== (int) $actor->id || $pending->target_profile !== $profile || (int) $pending->target_seed !== $seed)) {
                throw new RuntimeException('A different populated reset is pending; resume operation '.$pending->id.' with its original actor and target.');
            }
            $batch = $pending
                ? DB::table('demo_seed_batches')->where('id', $pending->batch_id)->first()
                : DB::table('demo_seed_batches')->where('status', 'completed')->orderByDesc('started_at')->first();
            if (! $batch) {
                throw new RuntimeException('A completed registered batch is required before populated reset.');
            }

            if ($dryRun) {
                if ($pending && $batch->status === 'retired') {
                    $events = DB::table('demo_retirement_operation_events')->where('operation_id', $pending->id)->orderBy('id')->get(['event', 'domain', 'outcome']);

                    return ['dry_run' => true, 'source_batch' => $batch->id, 'target_profile' => $profile, 'target_seed' => $seed, 'pending_operation' => $pending->id, 'replacement_batch' => $pending->replacement_batch_id, 'events' => $events->toArray()];
                }

                return ['dry_run' => true, 'source_batch' => $batch->id, 'target_profile' => $profile, 'target_seed' => $seed, 'retirement' => $this->retirement->run($actor, true)];
            }

            $key = 'reset:'.$batch->id.':'.$profile.':'.$seed;
            $operation = DB::transaction(function () use ($actor, $batch, $key, $profile, $seed, $pending) {
                $row = DB::table('demo_retirement_operations')->where('operation_key', $key)->lockForUpdate()->first();
                if ($row) {
                    if ((int) $row->actor_id !== (int) $actor->id || $row->batch_id !== $batch->id || $row->target_profile !== $profile || (int) $row->target_seed !== $seed) {
                        throw new RuntimeException('This reset operation is bound to a different actor, batch, or target.');
                    }

                    return $row;
                }
                if ($pending) {
                    throw new RuntimeException('A pending reset operation could not be resumed; review operation history.');
                }
                $id = strtolower((string) Str::ulid());
                $replacementBatchId = strtolower((string) Str::ulid());
                DB::table('demo_retirement_operations')->insert(['id' => $id, 'batch_id' => $batch->id, 'actor_id' => $actor->id, 'operation_key' => $key, 'target_profile' => $profile, 'target_seed' => $seed, 'replacement_batch_id' => $replacementBatchId, 'created_at' => now()]);

                return (object) ['id' => $id, 'batch_id' => $batch->id, 'actor_id' => $actor->id, 'target_profile' => $profile, 'target_seed' => $seed, 'replacement_batch_id' => $replacementBatchId];
            });

            $this->journal->record($operation->id, 'reset_started', ['source_batch' => $batch->id, 'profile' => $profile, 'seed' => $seed]);
            try {
                if ($batch->status !== 'retired') {
                    $retired = $this->retirement->run($actor, false);
                    $this->journal->record($operation->id, 'retirement_complete', $retired['domains']);
                    DB::table('demo_seed_batches')->where('id', $batch->id)->where('status', 'completed')->update(['status' => 'retired']);
                    $this->journal->record($operation->id, 'source_batch_retired', ['batch_id' => $batch->id]);
                }

                $replacement = $this->identity->seed($profile, $seed, $operation->replacement_batch_id);
                $this->journal->record($operation->id, 'identity_batch_ready', ['batch_id' => $replacement['id'], 'count' => $replacement['count']]);
                $catalog = $this->catalog->create($replacement['id']);
                $this->journal->record($operation->id, 'catalog_ready', $catalog);
                $billing = $this->billing->create($replacement['id']);
                $this->journal->record($operation->id, 'billing_ready', ['subscriptions' => $billing]);
                $this->journal->record($operation->id, 'reset_completed', ['replacement_batch' => $replacement['id']]);

                return ['dry_run' => false, 'source_batch' => $batch->id, 'replacement_batch' => $replacement['id'], 'catalog' => $catalog, 'subscriptions' => $billing];
            } catch (Throwable $error) {
                $this->journal->record($operation->id, 'reset_interrupted', ['error_type' => get_class($error)]);
                throw $error;
            }
        } finally {
            DB::select('SELECT pg_advisory_unlock(73120)');
        }
    }
}
