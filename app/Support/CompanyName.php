<?php

namespace App\Support;

use App\Repositories\SettingRepository;
use Illuminate\Support\HtmlString;

/**
 * The company name on payslips, the paysheet and report PDFs, styled word by word from Settings
 * (setting report_company_style: one entry per word with bold / italic / underline and its case).
 * With no style saved, each place prints the name as it always did.
 */
class CompanyName
{
    public const SETTING = 'report_company_style';

    public const CASE_AS_TYPED = 'as_typed';
    public const CASE_UPPER = 'upper';
    public const CASE_LOWER = 'lower';
    public const CASE_TITLE = 'title';

    /** Case choices shown in Settings. */
    public static function caseOptions(): array
    {
        return [
            self::CASE_AS_TYPED => 'As typed',
            self::CASE_UPPER => 'CAPITAL',
            self::CASE_LOWER => 'small',
            self::CASE_TITLE => 'Title Case',
        ];
    }

    /** The words of a name (any run of spaces separates them). */
    public static function words(string $name): array
    {
        return array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: [], 'strlen'));
    }

    /**
     * Saved styles cleaned up: [['bold' => bool, 'italic' => bool, 'underline' => bool, 'case' => …], …].
     * Anything unknown in the saved text is dropped.
     */
    public static function clean($styles): array
    {
        if (is_string($styles)) {
            $styles = json_decode($styles, true);
        }
        if (! is_array($styles)) {
            return [];
        }

        return array_values(array_map(function ($style) {
            $style = is_array($style) ? $style : [];
            $case = (string) ($style['case'] ?? self::CASE_AS_TYPED);

            return [
                'bold' => (bool) ($style['bold'] ?? false),
                'italic' => (bool) ($style['italic'] ?? false),
                'underline' => (bool) ($style['underline'] ?? false),
                'case' => array_key_exists($case, self::caseOptions()) ? $case : self::CASE_AS_TYPED,
            ];
        }, array_slice($styles, 0, 40)));
    }

    public static function styles(): array
    {
        return self::clean(app(SettingRepository::class)->all()[self::SETTING] ?? null);
    }

    /**
     * The name as HTML: each word with its saved style. With no style saved, the plain name in
     * $fallbackCase, so a place keeps its old look (e.g. the paysheet in capitals).
     */
    public static function html(string $name, string $fallbackCase = self::CASE_AS_TYPED): HtmlString
    {
        $styles = self::styles();
        $words = self::words($name);
        if (! $styles) {
            return new HtmlString(e(self::cased($name, $fallbackCase)));
        }

        $parts = [];
        foreach ($words as $index => $word) {
            $style = $styles[$index] ?? ['bold' => true, 'italic' => false, 'underline' => false, 'case' => $fallbackCase];
            $css = 'font-weight:' . ($style['bold'] ? '800' : '400') . ';font-style:' . ($style['italic'] ? 'italic' : 'normal')
                . ';text-decoration:' . ($style['underline'] ? 'underline' : 'none') . ';text-transform:none';
            $parts[] = '<span style="' . $css . '">' . e(self::cased($word, $style['case'])) . '</span>';
        }

        return new HtmlString('<span class="company-styled">' . implode(' ', $parts) . '</span>');
    }

    public static function cased(string $text, string $case): string
    {
        switch ($case) {
            case self::CASE_UPPER:
                return mb_strtoupper($text);
            case self::CASE_LOWER:
                return mb_strtolower($text);
            case self::CASE_TITLE:
                return mb_convert_case(mb_strtolower($text), MB_CASE_TITLE);
            default:
                return $text;
        }
    }
}
