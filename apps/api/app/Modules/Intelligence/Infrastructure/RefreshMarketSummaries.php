<?php

namespace App\Modules\Intelligence\Infrastructure;

use App\Modules\PropertyRadar\Application\DiscoveryQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

final class RefreshMarketSummaries implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $day = now()->toDateString();
        $query = app(DiscoveryQuery::class)->published()->whereIn('l.transaction_type', ['sale', 'rent'])->whereNotNull('l.asking_price_minor')
            ->groupBy('loc.city_id', 'p.property_type_id', 'l.transaction_type')
            ->selectRaw('?::date AS observed_on, loc.city_id, p.property_type_id, l.transaction_type, COUNT(*)::integer AS listing_count, percentile_disc(0.5) within group (order by l.asking_price_minor)::bigint AS median_asking_price_minor', [$day])
            ->selectRaw('percentile_disc(0.5) within group (order by CASE WHEN p.floor_area > 0 THEN (l.asking_price_minor / p.floor_area)::bigint ELSE NULL END)::bigint AS median_price_per_sqm_minor')
            ->selectRaw('COUNT(*) FILTER (WHERE l.published_at::date = ?::date)::integer AS new_listing_count', [$day])
            ->selectRaw('COUNT(*) FILTER (WHERE EXISTS (SELECT 1 FROM listing_price_history h WHERE h.listing_id=l.id AND h.recorded_at::date=?::date AND h.amount_minor > l.asking_price_minor))::integer AS price_reduction_count', [$day]);

        DB::transaction(function () use ($query, $day): void {
            DB::table('intelligence_market_daily')->where('observed_on', $day)->delete();
            $batch = [];
            foreach ($query->cursor() as $row) {
                $batch[] = (array) $row + ['created_at' => now()];
                if (count($batch) === 500) {
                    DB::table('intelligence_market_daily')->insert($batch);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                DB::table('intelligence_market_daily')->insert($batch);
            }
        });
    }
}
