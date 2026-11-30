<?php

namespace App\Modules\Catalog\Infrastructure;

use App\Modules\Identity\Domain\SecurityAudit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class ExpireListings implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function handle(SecurityAudit $audit): void
    {
        $count = DB::transaction(function () use ($audit) {
            $ids = DB::table('property_listings as l')->where('l.status', 'published')->where(function ($q) {
                $q->where('l.expires_at', '<=', now())->orWhere(function ($a) {
                    $a->where('l.transaction_type', 'auction')->whereNotExists(fn ($s) => $s->selectRaw('1')->from('auctions as a')->join('auction_schedules as sch', 'sch.auction_id', '=', 'a.id')->whereColumn('a.listing_id', 'l.id')->where('sch.status', 'scheduled')->where('sch.deadline_at', '>', now()));
                });
            })->orderBy('l.id')->lock('FOR UPDATE SKIP LOCKED')->limit(100)->pluck('l.id');
            if ($ids->isEmpty()) {
                return 0;
            }
            DB::table('listing_status_history')->insertUsing(['listing_id', 'previous_status', 'status', 'reason'], DB::table('property_listings')->whereIn('id', $ids)->select('id')->selectRaw("'published','expired','Scheduled expiry; outcome unknown.'"));
            DB::table('property_listings')->whereIn('id', $ids)->update(['status' => 'expired', 'updated_at' => now()]);
            $audit->record(null, 'catalog.listings_expired', 'catalog_batch', 'scheduler', [], ['status' => 'expired']);

            return $ids->count();
        });
        if ($count === 100) {
            self::dispatch();
        }
    }
}
