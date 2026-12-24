<?php

namespace App\Support;

/**
 * Rates can be typed as a percent or a decimal: "12%" and "0.12" both mean 12 %.
 * Without a % sign the number is a decimal (0.2 = 20 %).
 */
class Percent
{
    /**
     * "12%" -> 0.12, "0.12" -> 0.12, "" -> null; anything else is returned as given (validation reports it).
     *
     * @param  mixed  $value
     */
    public static function parse($value)
    {
        $text = str_replace([' ', ','], ['', '.'], trim((string) $value));
        if ($text === '') {
            return null;
        }
        if (preg_match('/^(\d+(?:\.\d+)?)%$/', $text, $match)) {
            return round((float) $match[1] / 100, 6);
        }

        return is_numeric($text) ? (float) $text : $value;
    }

    /**
     * 0.12 -> "12%" (for edit forms).
     *
     * @param  float|int|string|null  $fraction
     */
    public static function show($fraction): string
    {
        return rtrim(rtrim(number_format(((float) $fraction) * 100, 4, '.', ''), '0'), '.') . '%';
    }
}
