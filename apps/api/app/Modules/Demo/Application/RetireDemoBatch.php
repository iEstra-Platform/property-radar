<?php

namespace App\Modules\Demo\Application;

use App\Modules\Billing\Application\RetireDemoPaidSubscriptions;
use App\Modules\Billing\Application\RetireDemoSubscriptions;
use App\Modules\Catalog\Application\RetireDemoListings;
use App\Modules\CondoRadar\Application\RetireDemoDevelopments;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Coordinates independently committed, repeatable domain retirement actions. */
final class RetireDemoBatch
{
    public function __construct(
        private RetireDemoListings $listings,
        private RetireDemoDevelopments $developments,
        private RetireDemoSubscriptions $freeSubscriptions,
        private RetireDemoPaidSubscriptions $paidSubscriptions,
    ) {}

    /** @return array{dry_run:bool,domains:array<string,array<string,int|bool>>} */
    public function run(User $actor, bool $dryRun): array
    {
        if (! DB::selectOne('SELECT pg_try_advisory_lock(73120) AS locked')->locked) {
            throw new RuntimeException('Another demo operation is running.');
        }
        try {
            $batch = DB::table('demo_seed_batches')->where('status', 'completed')->orderByDesc('started_at')->first();
            if (! $batch) {
                throw new RuntimeException('A completed demo batch is required.');
            }

            $operation = null;
            if (! $dryRun) {
                $key = 'retire:'.$batch->id;
                $operation = DB::transaction(function () use ($actor, $batch, $key) {
                    $row = DB::table('demo_retirement_operations')->where('operation_key', $key)->lockForUpdate()->first();
                    if ($row) {
                        if ((int) $row->actor_id !== (int) $actor->id || $row->batch_id !== $batch->id) {
                            throw new RuntimeException('This retirement operation is bound to a different actor or batch.');
                        }

                        return $row;
                    }
                    $id = strtolower((string) Str::ulid());
                    DB::table('demo_retirement_operations')->insert(['id' => $id, 'batch_id' => $batch->id, 'actor_id' => $actor->id, 'operation_key' => $key, 'created_at' => now()]);

                    return (object) ['id' => $id, 'batch_id' => $batch->id, 'actor_id' => $actor->id];
                });
                $this->event($operation->id, 'started', null, ['batch_id' => $batch->id]);
            }

            $results = [];
            try {
                // Each operation commits its domain transition and audit atomically.
                // A failure leaves earlier categories complete; repeat the same command
                // to continue because all four operations are idempotent.
                $results['listings'] = $this->listings->run($actor, $dryRun);
                if ($operation) {
                    $this->event($operation->id, 'domain_completed', 'listings', $results['listings']);
                }
                $results['developments'] = $this->developments->run($actor, $dryRun);
                if ($operation) {
                    $this->event($operation->id, 'domain_completed', 'developments', $results['developments']);
                }
                $results['free_subscriptions'] = $this->freeSubscriptions->run($actor, $dryRun);
                if ($operation) {
                    $this->event($operation->id, 'domain_completed', 'free_subscriptions', $results['free_subscriptions']);
                }
                $results['paid_subscriptions'] = $this->paidSubscriptions->run($actor, $dryRun);
                if ($operation) {
                    $this->event($operation->id, 'domain_completed', 'paid_subscriptions', $results['paid_subscriptions']);
                }
            } catch (Throwable $error) {
                if (! $dryRun) {
                    $this->event($operation->id, 'interrupted', null, ['completed' => $results, 'error_type' => get_class($error)]);
                    throw new DemoBatchRetirementException($results, $error);
                }
                throw $error;
            }

            if ($operation) {
                $this->event($operation->id, 'completed', null, ['domains' => $results]);
            }

            return ['dry_run' => $dryRun, 'domains' => $results];
        } finally {
            DB::select('SELECT pg_advisory_unlock(73120)');
        }
    }

    /** @param array<string,mixed> $outcome */
    private function event(string $operationId, string $event, ?string $domain, array $outcome): void
    {
        DB::table('demo_retirement_operation_events')->insert([
            'operation_id' => $operationId,
            'event' => $event,
            'domain' => $domain,
            'outcome' => json_encode($outcome, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
