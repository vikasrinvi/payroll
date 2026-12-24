<?php

namespace App\Support;

use Carbon\Carbon;

/** How a report cell is shown, by its column type (money, days, number, percent, date, month, yesno, text). */
class ReportValue
{
    public static function format($value, string $type): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        switch ($type) {
            case 'money':
                return Money::format((float) $value, 2);
            case 'days':
            case 'number':
                return rtrim(rtrim(Money::format((float) $value, 2), '0'), '.');
            case 'percent':
                return rtrim(rtrim(number_format((float) $value, 2), '0'), '.') . '%';
            case 'date':
                return Carbon::parse($value)->format('d M Y');
            case 'month':
                return Carbon::createFromFormat('Y-m', $value)->format('M Y');
            case 'yesno':
                return $value ? 'Yes' : 'No';
        }

        return (string) $value;
    }
}
