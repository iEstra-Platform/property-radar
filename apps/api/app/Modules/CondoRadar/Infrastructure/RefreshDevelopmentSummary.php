<?php

namespace App\Modules\CondoRadar\Infrastructure;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

final class RefreshDevelopmentSummary implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public function __construct(public readonly int $developmentId) {}

    public function handle(): void
    {
        DB::transaction(function () {
            // Serialize source edits with summary refreshes so a refresh cannot
            // restore a projection based on a source that was just revoked.
            DB::select('SELECT pg_advisory_xact_lock(73121)');
            $prices = DB::table('condo_offers as o')->join('condo_unit_types as u', 'u.id', '=', 'o.unit_type_id')->join('condo_sources as offer_source', 'offer_source.id', '=', 'o.source_id')->where('offer_source.active', true)->whereRaw('length(trim(offer_source.reuse_authorization)) > 0')->where('u.development_id', $this->developmentId)->where('o.status', 'available')->whereNotNull('o.verified_at')->whereNotNull('o.price_minor')->selectRaw('MIN(o.price_minor) AS min_price,MAX(o.price_minor) AS max_price')->first();
            $count = DB::table('condo_unit_types as u')->where('u.development_id', $this->developmentId)->whereExists(fn ($query) => $query->selectRaw('1')->from('condo_offers as o')->join('condo_sources as offer_source', 'offer_source.id', '=', 'o.source_id')->where('offer_source.active', true)->whereRaw('length(trim(offer_source.reuse_authorization)) > 0')->whereColumn('o.unit_type_id', 'u.id')->where('o.status', 'available')->whereNotNull('o.verified_at'))->count();
            $latest = DB::table('condo_construction_updates as u')->join('condo_sources as source', 'source.id', '=', 'u.source_id')->where('source.active', true)->whereRaw('length(trim(source.reuse_authorization)) > 0')->where('u.development_id', $this->developmentId)->whereNotNull('u.verified_at')->max('u.update_date');
            $turnover = DB::table('condo_turnover_schedules as t')->join('condo_sources as source', 'source.id', '=', 't.source_id')->where('source.active', true)->whereRaw('length(trim(source.reuse_authorization)) > 0')->where('t.development_id', $this->developmentId)->whereNotNull('t.verified_at')->orderByRaw('COALESCE(target_date,actual_date) ASC')->selectRaw("CASE WHEN COALESCE(target_date,actual_date) IS NULL THEN 'Unknown' ELSE to_char(COALESCE(target_date,actual_date),'Mon YYYY') END AS turnover_summary")->value('turnover_summary');
            $monthly = DB::table('condo_payment_schedules as ps')->join('condo_offers as o', 'o.id', '=', 'ps.offer_id')->join('condo_unit_types as u', 'u.id', '=', 'o.unit_type_id')->join('condo_sources as offer_source', 'offer_source.id', '=', 'o.source_id')->join('condo_sources as payment_source', 'payment_source.id', '=', 'ps.source_id')->where('offer_source.active', true)->where('payment_source.active', true)->whereRaw('length(trim(offer_source.reuse_authorization)) > 0')->whereRaw('length(trim(payment_source.reuse_authorization)) > 0')->where('u.development_id', $this->developmentId)->where('o.status', 'available')->whereNotNull('o.verified_at')->whereNotNull('ps.verified_at')->whereNull('ps.superseded_at')->whereNotNull('ps.monthly_equity_minor')->min('ps.monthly_equity_minor');
            DB::table('condo_development_summaries')->updateOrInsert(['development_id' => $this->developmentId], ['min_verified_price_minor' => $prices?->min_price, 'max_verified_price_minor' => $prices?->max_price, 'min_verified_monthly_equity_minor' => $monthly, 'available_unit_type_count' => $count, 'latest_verified_construction_at' => $latest, 'turnover_summary' => $turnover, 'refreshed_at' => now()]);
        });
    }
}
