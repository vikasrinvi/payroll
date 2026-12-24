<?php

namespace App\Support;

/**
 * Text that starts with = + - @ is run as a formula when the CSV is opened in Excel
 * (e.g. a name typed as "=HYPERLINK(...)"). Such text gets a leading ' so Excel shows
 * it as plain text. Numbers (including negative amounts) are left as they are.
 */
class CsvCell
{
    /**
     * @param  mixed  $value
     */
    public static function safe($value)
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    public static function row(array $values): array
    {
        return array_map([self::class, 'safe'], $values);
    }
}
