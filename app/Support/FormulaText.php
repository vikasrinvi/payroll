<?php

namespace App\Support;

use App\Models\SalaryHead;

/**
 * Reads a payroll formula in plain words for the Formula Rules page:
 * "per_day_salary * (unpaid_days - pre_joining_unpaid_days)"
 *   -> "Per-day salary × (Unpaid (LOP) days − Days before joining)"
 */
class FormulaText
{
    /** @var array|null variable => words */
    private static $words;

    public static function words(): array
    {
        if (self::$words === null) {
            self::$words = __('formulas.variables');
            foreach (SalaryHead::all() as $head) {
                self::$words[$head->variable()] = $head->name;
            }
        }

        return self::$words;
    }

    public static function describe(?string $formula): string
    {
        $words = self::words();
        // Variables become words; helpers (min, iflte…) stay as written.
        $text = preg_replace_callback('/\b[a-z_][a-z0-9_]*\b/i', function ($match) use ($words) {
            return $words[$match[0]] ?? $match[0];
        }, (string) $formula);

        return strtr($text, ['*' => '×', '/' => '÷', ' - ' => ' − ']);
    }

    /** What a payroll line does: known lines have their own sentence, others are read from the formula. */
    public static function explain(string $code, ?string $formula, string $calculationType): string
    {
        $known = __('formulas.components.' . $code);
        if ($known !== 'formulas.components.' . $code) {
            return $known;
        }

        return $calculationType === 'fixed' ? 'The same fixed amount every month.' : 'Worked out as: ' . self::describe($formula);
    }
}
