<?php

namespace Tests\Feature;

use App\Support\Money;
use Tests\TestCase;

class CurrencyTest extends TestCase
{
    public function test_money_rounds_half_away_from_zero_without_float_error(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('1.01', Money::convert('1.005', '1'));
        $this->assertSame('2.68', Money::convert('2.675', '1'));
        $this->assertSame('37.09', Money::convert('97600.00', '0.00038'));
        $this->assertSame('13.00', Money::convert('12.50', '1', 0));
    }

    public function test_the_rate_in_force_on_the_expense_date_is_used(): void
    {
        $this->rate('EUR', '1.10', '2026-01-01');
        $this->rate('EUR', '1.20', '2026-11-15');
        $post = fn ($date) => $this->actingAs($this->employee)->postJson('/api/v1/expenses', $this->payload(['amount' => '100', 'currency' => 'EUR', 'expense_date' => $date]));

        $post('2026-11-14')->assertCreated()->assertJsonPath('data.base_amount', '110.00');
        $post('2026-11-15')->assertCreated()->assertJsonPath('data.base_amount', '120.00');
        $post('2025-12-31')->assertJsonValidationErrors('currency');
    }

    public function test_amounts_are_frozen_at_submission(): void
    {
        $this->rate('EUR', '1.10');
        $report = $this->submitted(null, [$this->expense(['amount' => '100', 'currency' => 'EUR'])]);
        $this->rate('EUR', '2.00', '2026-11-01');
        $this->actingAs($this->employee)->getJson("/api/v1/reports/$report->id")->assertJsonPath('data.total', '110.00');
    }

    public function test_a_used_rate_cannot_be_deleted_and_dates_are_unique(): void
    {
        $rate = $this->rate('EUR', '1.10');
        $this->expense(['currency' => 'EUR']);
        $this->actingAs($this->finance)->deleteJson("/api/v1/exchange-rates/$rate->id")->assertConflict();
        $this->postJson('/api/v1/exchange-rates', ['currency' => 'EUR', 'rate' => '1.3', 'effective_on' => '2026-01-01'])->assertJsonValidationErrors('effective_on');
        $this->postJson('/api/v1/exchange-rates', ['currency' => 'USD', 'rate' => '1.3', 'effective_on' => '2026-01-01'])->assertJsonValidationErrors('currency');
        $this->postJson('/api/v1/exchange-rates', ['currency' => 'GBP', 'rate' => '1.3', 'effective_on' => '2026-01-01'])->assertCreated();
    }
}
