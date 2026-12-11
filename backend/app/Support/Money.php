<?php

namespace App\Support;

/** Decimal arithmetic on strings. Floats never touch an amount. */
final class Money
{
    public static function add(string ...$amounts): string
    {
        return array_reduce($amounts, fn ($sum, $a) => bcadd($sum, $a, 2), '0.00');
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, 2);
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp($a, $b, 2);
    }

    /** Rounds half away from zero, as accountants expect. */
    public static function convert(string $amount, string $rate, int $decimals = 2): string
    {
        return bcadd(bcround(bcmul($amount, $rate, 10), $decimals, \RoundingMode::HalfAwayFromZero), '0', 2);
    }
}
