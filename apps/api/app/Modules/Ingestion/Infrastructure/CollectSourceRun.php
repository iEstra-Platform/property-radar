<?php

namespace App\Modules\Ingestion\Infrastructure;

use App\Modules\Ingestion\Application\SourceCollector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CollectSourceRun implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    /** @var array<int,int> */
    public array $backoff = [30, 120, 600];

    public int $timeout = 60;

    public function __construct(public readonly int $runId) {}

    public function handle(SourceCollector $collector): void
    {
        $collector->collect($this->runId);
    }

    public function failed(Throwable $exception): void
    {
        $run = DB::table('ingestion_runs')->where('id', $this->runId)->first();
        if (! $run || in_array($run->status, ['completed', 'partial', 'cancelled'], true)) {
            return;
        }
        DB::transaction(function () use ($run) {
            DB::table('ingestion_runs')->where('id', $run->id)->update(['status' => 'failed', 'completed_at' => now(), 'safe_error_message' => 'Collection failed. Review the source configuration and server logs.', 'error_code' => 'collection_failed', 'updated_at' => now()]);
            $source = DB::table('ingestion_sources')->where('id', $run->source_id)->lockForUpdate()->first();
            $failures = ((int) ($source->consecutive_failures ?? 0)) + 1;
            DB::table('ingestion_sources')->where('id', $run->source_id)->update([
                'last_failed_run_at' => now(), 'health_status' => $failures >= 3 ? 'failing' : 'degraded',
                'consecutive_failures' => min($failures, 32767), 'circuit_open_until' => $failures >= 3 ? now()->addMinutes(min(60, 2 ** min($failures - 3, 5))) : null, 'updated_at' => now(),
            ]);
        });
    }
}
