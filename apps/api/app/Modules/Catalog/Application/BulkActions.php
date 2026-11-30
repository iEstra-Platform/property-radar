<?php

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Infrastructure\TransitionListings;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BulkActions
{
    public function __construct(private SecurityAudit $audit) {}

    /** @param list<string> $ids */
    public function submit(User $actor, array $ids, string $status, string $reason, string $key): string
    {
        CatalogAccess::authorize($actor, 'catalog.bulk');
        CatalogAccess::authorize($actor, 'catalog.manage');
        sort($ids);

        return DB::transaction(function () use ($actor, $ids, $status, $reason, $key) {
            User::query()->where('id', $actor->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('catalog_bulk_batches')->where('actor_id', $actor->id)->where('idempotency_key', $key)->first();
            if ($existing) {
                abort_if(json_decode($existing->listing_ids, true) !== $ids || $existing->target_status !== $status || $existing->reason !== $reason, 409, 'This idempotency key belongs to a different operation.');
                $public = $existing->public_id;
            } else {
                $public = strtolower((string) Str::ulid());
                DB::table('catalog_bulk_batches')->insert(['public_id' => $public, 'actor_id' => $actor->id, 'idempotency_key' => $key, 'listing_ids' => json_encode($ids, JSON_THROW_ON_ERROR), 'target_status' => $status, 'reason' => $reason]);
                $this->audit->record($actor, 'catalog.bulk_queued', 'catalog_batch', $public, [], ['status' => $status], $reason);
            }
            if (! $existing || $existing->status === 'pending') {
                TransitionListings::dispatch($public)->afterCommit();
            }

            return $public;
        });
    }
}
