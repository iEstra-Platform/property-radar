<?php

namespace App\Modules\Catalog\Infrastructure;

use App\Modules\Catalog\Application\CatalogAccess;
use App\Modules\Catalog\Application\ListingWriter;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class TransitionListings implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public string $batch) {}

    public function handle(ListingWriter $writer): void
    {
        try {
            DB::transaction(function () use ($writer) {
                $batch = DB::table('catalog_bulk_batches')->where('public_id', $this->batch)->lockForUpdate()->firstOrFail();
                if ($batch->status !== 'pending') {
                    return;
                }
                $actor = User::query()->findOrFail($batch->actor_id);
                CatalogAccess::authorize($actor, 'catalog.bulk');
                $count = $writer->transitionMany($actor, json_decode($batch->listing_ids, true, 512, JSON_THROW_ON_ERROR), $batch->target_status, $batch->reason);
                DB::table('catalog_bulk_batches')->where('id', $batch->id)->update(['status' => 'completed', 'processed_count' => $count, 'completed_at' => now(), 'updated_at' => now()]);
            });
        } catch (ValidationException|HttpExceptionInterface) {
            $this->markFailed();
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed();
    }

    private function markFailed(): void
    {
        DB::table('catalog_bulk_batches')->where('public_id', $this->batch)->where('status', 'pending')->update(['status' => 'failed', 'completed_at' => now(), 'updated_at' => now()]);
    }
}
