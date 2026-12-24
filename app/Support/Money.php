<?php

namespace App\Support;

/**
 * One way to show amounts everywhere: Indian digit grouping, two decimals,
 * no currency prefix (the whole app is in rupees).
 *   Money::format(1234567.5) -> "12,34,567.50"
 */
class Money
{
    /**
     * @param  float|int|string|null  $amount
     */
    public static function format($amount, int $decimals = 2): string
    {
        $number = (float) $amount;
        $negative = $number < 0;
        [$integer, $fraction] = array_pad(explode('.', number_format(abs($number), $decimals, '.', '')), 2, '');
        if (strlen($integer) > 3) {
            $integer = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($integer, 0, -3)) . ',' . substr($integer, -3);
        }

        return ($negative && (float) ($integer . '.' . $fraction) != 0.0 ? '-' : '') . $integer . ($decimals > 0 ? '.' . $fraction : '');
    }
}
