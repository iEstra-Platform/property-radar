<?php

namespace Tests\Feature;

use App\Modules\Intelligence\Infrastructure\RefreshMarketSummaries;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class IntelligenceTest extends TestCase
{
    public function test_rental_calculator_validates_and_returns_disclosed_estimates(): void
    {
        $this->postJson('/api/v1/intelligence/calculators/rental', [
            'price_minor' => 10_000_000,
            'monthly_rent_minor' => 100_000,
            'vacancy_bps' => 1000,
            'monthly_costs_minor' => 20_000,
        ])->assertOk()->assertJsonPath('data.data.annual_net_operating_income_minor', 840_000)
            ->assertJsonPath('data.data.net_operating_yield_bps', 840)
            ->assertJsonPath('data.currency', 'PHP')
            ->assertJsonStructure(['data' => ['assumptions']]);
    }

    public function test_calculator_rejects_unbounded_assumptions(): void
    {
        $this->postJson('/api/v1/intelligence/calculators/mortgage', [
            'principal_minor' => 10_000_000,
            'annual_rate_bps' => 9000,
            'term_months' => 360,
        ])->assertUnprocessable();
    }

    public function test_assistant_search_requires_an_authenticated_verified_account(): void
    {
        $this->postJson('/api/v1/intelligence/assistant/search', ['query' => 'Find foreclosed properties in Mandaue'])->assertUnauthorized();
    }

    public function test_market_summary_requires_a_city_and_property_type(): void
    {
        $this->getJson('/api/v1/intelligence/market?from=2026-01-01&to=2026-01-31&transaction=sale')->assertUnprocessable();
    }

    public function test_market_summary_rejects_a_date_range_over_the_limit(): void
    {
        $this->getJson('/api/v1/intelligence/market?from=2020-01-01&to=2026-01-01&city=01arz3ndektsv4rrffq69g5favd&type=01arz3ndektsv4rrffq69g5favd&transaction=rent')->assertUnprocessable();
    }

    public function test_daily_market_refresh_is_idempotent_for_empty_catalog(): void
    {
        $job = new RefreshMarketSummaries;
        $job->handle();
        $job->handle();

        $this->assertSame(0, DB::table('intelligence_market_daily')->where('observed_on', now()->toDateString())->count());
    }
}
