<?php

namespace App\Modules\CondoRadar\Application;

use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Identity\Application\PrivilegedAccess;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Unpublishes registered fictional projects while retaining all project history. */
final class RetireDemoDevelopments
{
    public function __construct(private DemoGuard $guard, private SecurityAudit $audit) {}

    /** @return array{eligible:int,blocked:int,already_unpublished:int,dry_run:bool} */
    public function run(User $actor, bool $dryRun): array
    {
        $this->guard->assertSafe();
        PrivilegedAccess::authorize($actor, 'condo.manage');

        return DB::transaction(function () use ($actor, $dryRun) {
            if (! DB::selectOne('SELECT pg_try_advisory_xact_lock(73120) AS locked')->locked) {
                throw new RuntimeException('Another demo operation is running.');
            }
            $batch = DB::table('demo_seed_batches')->where('status', 'completed')->orderByDesc('started_at')->lockForUpdate()->first();
            if (! $batch) {
                throw new RuntimeException('A completed demo batch is required.');
            }
            $registered = DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'condo_developments')->where('created_by_batch', true)->whereNull('removed_at')->orderBy('record_id')->limit(501)->pluck('record_id');
            if ($registered->count() > 500) {
                throw new RuntimeException('Batch exceeds the reviewed retirement bound.');
            }
            $rows = DB::table('condo_developments')->whereIn('public_id', $registered)->orderBy('id')->lockForUpdate()->get(['id', 'public_id', 'is_published']);
            if ($rows->count() !== $registered->count()) {
                throw new RuntimeException('A registered development is missing; review the batch.');
            }
            $manuallyEdited = DB::table('audit_events')->where('target_type', 'developments')->whereIn('target_id', $registered)->distinct()->pluck('target_id')->all();
            $eligible = $rows->filter(fn ($row) => $row->is_published && ! in_array($row->public_id, $manuallyEdited, true));
            $already = $rows->where('is_published', false)->count();
            $blocked = $rows->count() - $eligible->count() - $already;
            if (! $dryRun && $eligible->isNotEmpty()) {
                DB::table('condo_developments')->whereIn('id', $eligible->pluck('id'))->update(['is_published' => false, 'updated_at' => now()]);
                $this->audit->record($actor, 'demo.developments_unpublished', 'demo_batch', $batch->id, [], ['count' => $eligible->count()], 'Unpublish registered fictional condo fixtures; retain project and source history.');
            }

            return ['eligible' => $eligible->count(), 'blocked' => $blocked, 'already_unpublished' => $already, 'dry_run' => $dryRun];
        });
    }
}
