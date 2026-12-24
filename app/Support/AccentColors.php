<?php

namespace App\Support;

/**
 * The accent colour and its tints as plain colours (CSS variables --payroll-accent-*). Worked out here and not
 * with CSS color-mix(), which older browsers do not know: there the whole declaration is lost, and with it
 * the backgrounds of buttons, the menu and badges.
 */
class AccentColors
{
    // Percent of accent over nothing (a…), mixed with black (d…) and with white (w…); public/css/payroll.css uses these.
    private const TRANSPARENT = [7, 8, 10, 12, 14, 15, 18, 28, 30, 35, 40, 45];
    private const DARK = [60, 88];
    private const WHITE = [55, 72];

    public static function css(?string $accent): string
    {
        $hex = self::hex($accent);
        [$red, $green, $blue] = self::channels($hex);
        $vars = ['--payroll-accent' => $hex];
        foreach (self::TRANSPARENT as $percent) {
            $vars['--payroll-accent-a' . $percent] = 'rgba(' . $red . ', ' . $green . ', ' . $blue . ', ' . ($percent / 100) . ')';
        }
        foreach (self::DARK as $percent) {
            $vars['--payroll-accent-d' . $percent] = self::mix($hex, $percent, '#000000');
        }
        foreach (self::WHITE as $percent) {
            $vars['--payroll-accent-w' . $percent] = self::mix($hex, $percent, '#ffffff');
        }

        return ':root { ' . collect($vars)->map(function ($value, $name) {
            return $name . ': ' . $value . ';';
        })->implode(' ') . ' }';
    }

    /** $percent of $color, the rest of $other. */
    public static function mix(string $color, int $percent, string $other): string
    {
        $one = self::channels(self::hex($color));
        $two = self::channels(self::hex($other));
        $mixed = '#';
        foreach ($one as $index => $value) {
            $mixed .= sprintf('%02x', (int) round($value * $percent / 100 + $two[$index] * (100 - $percent) / 100));
        }

        return $mixed;
    }

    private static function hex(?string $color): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', (string) $color) ? strtolower($color) : '#7367f0';
    }

    private static function channels(string $hex): array
    {
        return array_map('hexdec', str_split(substr($hex, 1), 2));
    }
}
