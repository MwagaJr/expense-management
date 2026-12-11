<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

class ExchangeRates
{
    /**
     * Converts using the rate in force on the date of the expense.
     *
     * @return array{exchange_rate_id: ?int, exchange_rate: string, base_amount: string}
     */
    public function convert(string $amount, string $currency, string $date): array
    {
        $base = config('expenses.base_currency');
        if ($currency === $base) {
            return ['exchange_rate_id' => null, 'exchange_rate' => '1', 'base_amount' => Money::add($amount)];
        }

        $rate = ExchangeRate::where('currency', $currency)->where('effective_on', '<=', $date)->latest('effective_on')->first()
            ?? throw ValidationException::withMessages(['currency' => "There is no $currency exchange rate for $date. Ask Finance to add one."]);

        $converted = Money::convert($amount, $rate->rate, Currency::find($base)?->decimals ?? 2);
        if (Money::cmp($converted, '0') <= 0) {
            throw ValidationException::withMessages(['amount' => "This amount is worth nothing in $base after conversion."]);
        }

        return ['exchange_rate_id' => $rate->id, 'exchange_rate' => $rate->rate, 'base_amount' => $converted];
    }
}
