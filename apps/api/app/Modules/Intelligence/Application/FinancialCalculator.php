<?php

namespace App\Modules\Intelligence\Application;

use Illuminate\Validation\ValidationException;

/** Financial inputs and outputs are integer PHP minor units. */
final class FinancialCalculator
{
    /** @param array<string, int> $input
     *  @return array<string, int|float|null> */
    public function calculate(string $kind, array $input): array
    {
        return match ($kind) {
            'mortgage' => $this->mortgage($input),
            'equity' => $this->equity($input),
            'acquisition' => $this->acquisition($input),
            'rental' => $this->rental($input),
            default => throw ValidationException::withMessages(['kind' => 'Choose a supported calculator.']),
        };
    }

    /** @param array<string, int> $input
     *  @return array<string, int> */
    private function mortgage(array $input): array
    {
        $principal = $this->amount($input, 'principal_minor');
        $months = $this->bounded($input, 'term_months', 1, 600);
        $rateBps = $this->bounded($input, 'annual_rate_bps', 0, 6000);
        if ($rateBps === 0) {
            $monthly = intdiv($principal + $months - 1, $months);
        } else {
            // Fixed-point annuity factor (1e8); only the final minor-unit amount is rounded.
            $scale = 100_000_000;
            $monthlyRate = max(1, intdiv($rateBps * $scale + 60_000, 120_000));
            $discount = $scale;
            for ($i = 0; $i < $months; $i++) {
                $discount = intdiv($discount * $scale + intdiv($scale + $monthlyRate, 2), $scale + $monthlyRate);
            }
            $denominator = max(1, $scale - $discount);
            $monthly = $this->mulDivRounded($principal, $monthlyRate, $denominator);
        }

        return ['monthly_payment_minor' => $monthly, 'total_payment_minor' => $monthly * $months, 'total_interest_minor' => max(0, $monthly * $months - $principal), 'assumption_rate_bps' => $rateBps, 'term_months' => $months];
    }

    /** @param array<string, int> $input
     *  @return array<string, int> */
    private function equity(array $input): array
    {
        $price = $this->amount($input, 'price_minor');
        $reservation = $this->bounded($input, 'reservation_fee_minor', 0, $price);
        $equityBps = $this->bounded($input, 'equity_bps', 0, 10000);
        $months = $this->bounded($input, 'equity_months', 1, 600);
        $equity = $this->mulDivRounded($price, $equityBps, 10000);
        $remaining = max(0, $equity - $reservation);

        return ['equity_minor' => $equity, 'reservation_fee_minor' => $reservation, 'monthly_equity_minor' => intdiv($remaining + intdiv($months, 2), $months), 'remaining_balance_minor' => $price - $equity, 'equity_months' => $months];
    }

    /** @param array<string, int> $input
     *  @return array<string, int> */
    private function acquisition(array $input): array
    {
        $price = $this->amount($input, 'price_minor');
        $keys = ['closing_costs_minor', 'renovation_minor', 'furnishing_minor', 'insurance_minor', 'taxes_minor'];
        $total = $price;
        $result = ['price_minor' => $price];
        foreach ($keys as $key) {
            $result[$key] = $this->bounded($input, $key, 0, 900_000_000_000_000);
            $total += $result[$key];
        }
        $result['total_acquisition_cost_minor'] = $total;

        return $result;
    }

    /** @param array<string, int> $input
     *  @return array<string, int|null> */
    private function rental(array $input): array
    {
        $price = $this->amount($input, 'price_minor');
        $monthlyRent = $this->bounded($input, 'monthly_rent_minor', 0, 900_000_000_000_000);
        $vacancyBps = $this->bounded($input, 'vacancy_bps', 0, 10000);
        $monthlyCosts = $this->bounded($input, 'monthly_costs_minor', 0, 900_000_000_000_000);
        $annualGross = $monthlyRent * 12;
        $annualEffective = $this->mulDivRounded($annualGross, 10000 - $vacancyBps, 10000);
        $annualCosts = $monthlyCosts * 12;
        $net = $annualEffective - $annualCosts;

        return [
            'annual_gross_rent_minor' => $annualGross,
            'annual_effective_rent_minor' => $annualEffective,
            'annual_operating_costs_minor' => $annualCosts,
            'annual_net_operating_income_minor' => $net,
            'gross_yield_bps' => $price > 0 ? $this->mulDivRounded($annualGross, 10000, $price) : 0,
            'net_operating_yield_bps' => $price > 0 ? $this->mulDivRounded($net, 10000, $price) : 0,
            'monthly_cash_flow_minor' => intdiv($net, 12),
            'simple_payback_months' => $net > 0 ? $this->mulDivRounded($price, 12, $net) : null,
        ];
    }

    /** @param array<string,int> $input */
    private function amount(array $input, string $key): int
    {
        return $this->bounded($input, $key, 1, 900_000_000_000_000);
    }

    /** @param array<string,int> $input */
    private function bounded(array $input, string $key, int $min, int $max): int
    {
        $value = $input[$key] ?? null;
        if (! is_int($value) || $value < $min || $value > $max) {
            throw ValidationException::withMessages([$key => 'Enter a whole-number value within the supported range.']);
        }

        return $value;
    }

    private function mulDivRounded(int $value, int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            return 0;
        }
        $negative = (($value < 0) xor ($numerator < 0));
        $value = abs($value);
        $numerator = abs($numerator);
        $quotient = intdiv($value, $denominator);
        $remainder = $value % $denominator;
        if ($quotient !== 0 && $numerator > intdiv(PHP_INT_MAX, $quotient)) {
            throw ValidationException::withMessages(['amount' => 'The requested calculation exceeds the safe integer range.']);
        }
        if ($remainder !== 0 && $numerator > intdiv(PHP_INT_MAX - intdiv($denominator, 2), $remainder)) {
            throw ValidationException::withMessages(['amount' => 'The requested calculation exceeds the safe integer range.']);
        }
        $result = $quotient * $numerator + intdiv($remainder * $numerator + intdiv($denominator, 2), $denominator);

        return $negative ? -$result : $result;
    }
}
