<?php

namespace Tests\Unit;

use App\Modules\Intelligence\Application\FinancialCalculator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FinancialCalculatorTest extends TestCase
{
    public function test_zero_interest_mortgage_uses_exact_minor_units(): void
    {
        $result = (new FinancialCalculator)->calculate('mortgage', ['principal_minor' => 1_000_001, 'annual_rate_bps' => 0, 'term_months' => 12]);

        $this->assertSame(83_334, $result['monthly_payment_minor']);
        $this->assertSame(1_000_008, $result['total_payment_minor']);
        $this->assertSame(7, $result['total_interest_minor']);
    }

    public function test_fixed_point_mortgage_payment_is_reproducible_with_interest(): void
    {
        $result = (new FinancialCalculator)->calculate('mortgage', ['principal_minor' => 10_000_000, 'annual_rate_bps' => 500, 'term_months' => 360]);

        $this->assertSame(53_682, $result['monthly_payment_minor']);
        $this->assertSame(19_325_520, $result['total_payment_minor']);
    }

    public function test_equity_payment_respects_reservation_and_rounds_minor_units(): void
    {
        $result = (new FinancialCalculator)->calculate('equity', ['price_minor' => 10_000_000, 'equity_bps' => 2000, 'equity_months' => 10, 'reservation_fee_minor' => 500_000]);

        $this->assertSame(2_000_000, $result['equity_minor']);
        $this->assertSame(150_000, $result['monthly_equity_minor']);
        $this->assertSame(8_000_000, $result['remaining_balance_minor']);
    }

    public function test_rental_calculator_applies_vacancy_and_operating_costs(): void
    {
        $result = (new FinancialCalculator)->calculate('rental', ['price_minor' => 10_000_000, 'monthly_rent_minor' => 100_000, 'vacancy_bps' => 1000, 'monthly_costs_minor' => 20_000]);

        $this->assertSame(1_080_000, $result['annual_effective_rent_minor']);
        $this->assertSame(840_000, $result['annual_net_operating_income_minor']);
        $this->assertSame(840, $result['net_operating_yield_bps']);
        $this->assertSame(70_000, $result['monthly_cash_flow_minor']);
    }

    public function test_negative_net_operating_income_remains_a_negative_result(): void
    {
        $result = (new FinancialCalculator)->calculate('rental', ['price_minor' => 10_000_000, 'monthly_rent_minor' => 10_000, 'vacancy_bps' => 0, 'monthly_costs_minor' => 20_000]);

        $this->assertSame(-120_000, $result['annual_net_operating_income_minor']);
        $this->assertSame(-120, $result['net_operating_yield_bps']);
        $this->assertNull($result['simple_payback_months']);
    }

    public function test_unknown_calculator_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        (new FinancialCalculator)->calculate('unknown', []);
    }
}
