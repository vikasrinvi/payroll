<?php

namespace App\Support;

/**
 * Rupee amounts in words using the Indian system (thousand, lakh, crore),
 * e.g. 133189.9 -> "Rupees One Lakh Thirty Three Thousand One Hundred Eighty Nine and Ninety Paise Only".
 */
class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /**
     * @param  float|int|string|null  $amount
     */
    public static function rupees($amount): string
    {
        $amount = round(max(0, (float) $amount), 2);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);

        $words = 'Rupees ' . ($rupees > 0 ? self::number($rupees) : 'Zero');
        if ($paise > 0) {
            $words .= ' and ' . self::number($paise) . ' Paise';
        }

        return $words . ' Only';
    }

    /**
     * Payslip style, e.g. 40026 -> "Rupees Forty Thousand and Twenty Six only",
     * 13384.92 -> "Rupees Thirteen Thousand Three Hundred and Eighty Four and Ninety Two Paise only".
     *
     * @param  float|int|string|null  $amount
     */
    public static function payslip($amount): string
    {
        $amount = round(max(0, (float) $amount), 2);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);

        $words = 'Rupees ' . ($rupees > 0 ? self::number($rupees, true) : 'Zero');
        if ($paise > 0) {
            $words .= ' and ' . self::belowHundred($paise) . ' Paise';
        }

        return $words . ' only';
    }

    private static function number(int $value, bool $andBeforeLast = false): string
    {
        $parts = self::numberParts($value);
        if ($andBeforeLast && count($parts) > 1 && $value % 100 > 0) {
            $last = array_pop($parts);

            return implode(' ', $parts) . ' and ' . $last;
        }

        return implode(' ', $parts);
    }

    private static function numberParts(int $value): array
    {
        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$unit, $label]) {
            if ($value >= $unit) {
                $count = intdiv($value, $unit);
                // Above 99 crore the crore count itself is spelled the same way.
                $parts[] = ($count >= 100 ? self::number($count) : self::belowHundred($count)) . ' ' . $label;
                $value %= $unit;
            }
        }

        if ($value > 0) {
            $parts[] = self::belowHundred($value);
        }

        return $parts;
    }

    private static function belowHundred(int $value): string
    {
        if ($value < 20) {
            return self::ONES[$value];
        }

        return trim(self::TENS[intdiv($value, 10)] . ' ' . self::ONES[$value % 10]);
    }
}
