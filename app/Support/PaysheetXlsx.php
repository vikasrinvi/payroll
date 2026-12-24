<?php

namespace App\Support;

use Illuminate\Support\Collection;
use ZipArchive;

/**
 * The paysheet as an Excel file laid out like the sheet on screen and its print: the company name and
 * month on top, the band headings (Earnings, Contribution…) over their columns, one Excel column per
 * paysheet column with its headings / values one under the other in the cell, borders, bold headings
 * and totals. Amounts that stand alone in a cell (Gross, Net…) are numbers, so Excel can add them.
 */
class PaysheetXlsx
{
    // Cell styles (index into cellXfs below).
    private const NORMAL = 0;
    private const COMPANY = 1;
    private const TITLE = 2;
    private const NOTE = 3;
    private const NOTE_RIGHT = 4;
    private const HEAD = 5;
    private const HEAD_RIGHT = 6;
    private const BAND = 7;
    private const TEXT = 8;
    private const TEXT_RIGHT = 9;
    private const NUMBER = 10;
    private const TOTAL = 11;
    private const TOTAL_RIGHT = 12;
    private const TOTAL_NUMBER = 13;
    private const DAYS = 14;
    private const TOTAL_DAYS = 15;
    private const TEXT_LINE = 16;
    private const TOTAL_LINE = 17;

    /** @return string path of the written file */
    public static function write(array $groups, array $keys, Collection $sheet, array $header): string
    {
        $keys = array_values(array_diff($keys, ['sign']));
        $count = count($keys);
        [$rows, $merges, $heights] = self::titleRows($count, $header);

        // Two header rows: a band heading over its columns; the other headings cover both rows.
        $bandRow = 5;
        $headRow = 6;
        $rows[$bandRow] = [];
        $rows[$headRow] = [];
        $index = 0;
        $headLines = 1;
        foreach (PaysheetColumns::bands($keys) as [$label, $bandKeys]) {
            $first = $index;
            foreach ($bandKeys as $key) {
                [$headings, , $right] = $groups[$key];
                $column = self::column($index);
                $style = $right ? self::HEAD_RIGHT : self::HEAD;
                $headLines = max($headLines, count($headings));
                if ($label === '') {
                    $rows[$bandRow][] = self::cell($column . $bandRow, implode("\n", $headings), $style);
                    $rows[$headRow][] = self::cell($column . $headRow, '', $style);
                    $merges[] = $column . $bandRow . ':' . $column . $headRow;
                } else {
                    $rows[$bandRow][] = self::cell($column . $bandRow, $index === $first ? strtoupper($label) : '', self::BAND);
                    $rows[$headRow][] = self::cell($column . $headRow, implode("\n", $headings), $style);
                }
                $index++;
            }
            if ($label !== '' && $index - 1 > $first) {
                $merges[] = self::column($first) . $bandRow . ':' . self::column($index - 1) . $bandRow;
            }
        }
        $heights[$bandRow] = 18;
        $heights[$headRow] = 12 * $headLines + 4;

        // One row per employee, then the totals.
        $widths = array_fill(0, $count, 8);
        foreach ($keys as $c => $key) {
            foreach ($groups[$key][0] as $heading) {
                $widths[$c] = max($widths[$c], mb_strlen($heading) + 2);
            }
        }
        $r = $headRow;
        $lineRow = function (array $cellsByKey, bool $total) use (&$r, &$rows, &$heights, &$widths, $keys, $groups) {
            $r++;
            $rows[$r] = [];
            $lines = 1;
            foreach ($keys as $c => $key) {
                $values = array_map([self::class, 'plain'], $cellsByKey[$key] ?? []);
                $lines = max($lines, count($values));
                foreach ($values as $value) {
                    $widths[$c] = max($widths[$c], min(48, mb_strlen($value) + 2));
                }
                $right = $groups[$key][2];
                $ref = self::column($c) . $r;
                // A lone amount is a number (Excel adds it); several lines stay text, one under the other.
                if (count($values) === 1 && $right && preg_match('/^-?[\d,]+\.\d{2}$/', $values[0])) {
                    $rows[$r][] = self::number($ref, (float) str_replace(',', '', $values[0]), $total ? self::TOTAL_NUMBER : self::NUMBER);
                } else {
                    $rows[$r][] = self::cell($ref, implode("\n", $values), $total ? ($right ? self::TOTAL_RIGHT : self::TOTAL) : ($right ? self::TEXT_RIGHT : self::TEXT));
                }
            }
            $heights[$r] = 12 * $lines + 3;
        };
        foreach ($sheet->values() as $i => $line) {
            $cells = [];
            foreach ($keys as $key) {
                $cells[$key] = $groups[$key][3]($line, $i);
            }
            $lineRow($cells, false);
        }
        $totals = [];
        foreach ($keys as $key) {
            $totals[$key] = $key === 'employee' ? [PaysheetColumns::totalLabel($sheet)] : ($groups[$key][4] ?? []);
        }
        $lineRow($totals, true);

        return self::zip($rows, $merges, $heights, $widths, $headRow, $header['sheet'], self::page($header));
    }

    /**
     * The paysheet as plain data in Excel: one value per column (Pres, EL, CL… each in its own column),
     * with the same title rows on top and the band headings (Earnings…) merged over their columns.
     */
    public static function writeFlat(array $groups, array $keys, Collection $sheet, array $header): string
    {
        $keys = array_values(array_diff($keys, ['sign']));
        $table = PaysheetColumns::csvRows($groups, $keys, $sheet);
        // csvRows starts with the band row when there are bands: it has blanks, a heading row never does.
        $hasBands = in_array('', array_map('strval', $table[0]), true);
        $width = max(array_map('count', $table));
        [$rows, $merges, $heights] = self::titleRows($width, $header);
        $widths = array_fill(0, $width, 8);

        // Band headings merged over their columns, then one heading per column.
        $r = 4;
        if ($hasBands) {
            $r++;
            $rows[$r] = [];
            $c = 0;
            foreach (PaysheetColumns::bands($keys) as [$label, $bandKeys]) {
                $span = 0;
                foreach ($bandKeys as $key) {
                    [$headings, , , , , $fields] = $groups[$key];
                    $span += $fields ? count($headings) : 1;
                }
                for ($i = 0; $i < $span; $i++) {
                    $rows[$r][] = self::cell(self::column($c + $i) . $r, $i === 0 ? strtoupper($label) : '', $label === '' ? self::NORMAL : self::BAND);
                }
                if ($label !== '' && $span > 1) {
                    $merges[] = self::column($c) . $r . ':' . self::column($c + $span - 1) . $r;
                }
                $c += $span;
            }
            array_shift($table);
        }
        // What each column holds: amounts and days are numbers; codes, IDs and names stay text.
        $kinds = [];
        foreach ($keys as $key) {
            [$headings, , $right, , , $fields] = $groups[$key];
            $kind = $key === 'days' ? 'days' : ($right ? 'amount' : 'text');
            $kinds = array_merge($kinds, array_fill(0, $fields ? count($headings) : 1, $kind));
        }
        $head = array_shift($table);
        $r++;
        $headRow = $r;
        $rows[$r] = [];
        foreach ($head as $c => $text) {
            $rows[$r][] = self::cell(self::column($c) . $r, (string) $text, self::HEAD);
            $widths[$c] = max($widths[$c], min(30, mb_strlen((string) $text) + 2));
        }
        $lastIndex = count($table) - 1;
        foreach ($table as $i => $line) {
            $r++;
            $total = $i === $lastIndex;
            $rows[$r] = [];
            foreach ($line as $c => $value) {
                $value = (string) $value;
                $ref = self::column($c) . $r;
                $widths[$c] = max($widths[$c] ?? 8, min(50, (int) ceil(mb_strlen($value) * 1.1) + 2));
                // Amounts and days are numbers, so Excel adds them.
                $kind = $kinds[$c] ?? 'text';
                if ($kind !== 'text' && is_numeric($value)) {
                    $style = $kind === 'days' ? ($total ? self::TOTAL_DAYS : self::DAYS) : ($total ? self::TOTAL_NUMBER : self::NUMBER);
                    $rows[$r][] = self::number($ref, (float) $value, $style);
                } else {
                    $rows[$r][] = self::cell($ref, $value, $total ? self::TOTAL_LINE : self::TEXT_LINE);
                }
            }
        }

        return self::zip($rows, $merges, $heights, $widths, $headRow, $header['sheet'], self::page($header));
    }

    /**
     * A Payroll Reports result in Excel, with the same title rows as the paysheet: one value per column,
     * group lines, subtotals and the grand total. Amounts and days are numbers, so Excel can add them;
     * an employee's several rows have the name, code… merged, as on screen.
     */
    public static function writeReport(\App\Reports\ReportEngine $engine, array $result, array $header): string
    {
        $columns = $result['columns'];
        $count = count($columns) + 1;
        [$rows, $merges, $heights] = self::titleRows(max(2, $count), $header);
        // Two columns only: a "merge" of one cell would make Excel repair the file.
        $merges = array_values(array_filter($merges, function ($range) {
            [$from, $to] = explode(':', $range);

            return $from !== $to;
        }));

        $headRow = 5;
        $widths = [7];
        $rows[$headRow] = [self::cell('A' . $headRow, 'Sr. No.', self::HEAD)];
        $c = 1;
        foreach ($columns as $column) {
            $numeric = in_array($column['type'], ['money', 'number', 'days', 'percent'], true);
            $rows[$headRow][] = self::cell(self::column($c) . $headRow, $column['label'], $numeric ? self::HEAD_RIGHT : self::HEAD);
            $widths[$c] = max(8, min(24, mb_strlen($column['label']) + 2));
            $c++;
        }

        // One cell: a number when the column holds numbers, otherwise the text as shown.
        $put = function (int $c, int $r, $value, string $type, bool $total) use (&$widths, $engine) {
            $ref = self::column($c) . $r;
            $text = self::plain($engine->csvValue($value, $type));
            $widths[$c] = max($widths[$c], min(60, (int) ceil(mb_strlen($text) * 1.1) + 2));
            if ($text !== '' && is_numeric($text) && in_array($type, ['money', 'number', 'days', 'percent'], true)) {
                $style = ['money' => $total ? self::TOTAL_NUMBER : self::NUMBER, 'days' => $total ? self::TOTAL_DAYS : self::DAYS][$type] ?? ($total ? self::TOTAL_RIGHT : self::TEXT_RIGHT);

                return self::number($ref, (float) $text, $style);
            }

            return self::cell($ref, $text, $total ? self::TOTAL_LINE : self::TEXT_LINE);
        };
        // Sub-total and grand-total lines: the words in the first column unless it holds a total itself.
        $sumRow = function (int $r, string $label, array $values) use ($columns, $put, $count) {
            $firstKey = array_key_first($columns);
            $hasRoom = $firstKey !== null && ! array_key_exists($firstKey, $values);
            $cells = [self::cell('A' . $r, $hasRoom || $count === 1 ? '' : $label, self::TOTAL_LINE)];
            $c = 1;
            foreach ($columns as $key => $column) {
                $cells[] = $c === 1 && $hasRoom
                    ? $put($c, $r, $label, 'text', true)
                    : $put($c, $r, $values[$key] ?? null, $column['type'], true);
                $c++;
            }

            return $cells;
        };

        $r = $headRow;
        foreach ($result['lines'] as $line) {
            $r++;
            if ($line['kind'] === 'group') {
                $rows[$r] = [self::cell('A' . $r, $line['label'] . ' (' . $line['count'] . ')', self::TOTAL_LINE)];
                for ($c = 1; $c < $count; $c++) {
                    $rows[$r][] = self::cell(self::column($c) . $r, '', self::TOTAL_LINE);
                }
                if ($count > 1) {
                    $merges[] = 'A' . $r . ':' . self::column($count - 1) . $r;
                }
                continue;
            }
            if ($line['kind'] === 'subtotal') {
                $rows[$r] = $sumRow($r, $line['label'], $line['values']);
                continue;
            }
            $span = $line['span'] ?? null;
            $merged = $line['merged'] ?? [];
            $rows[$r] = [$span === 0 ? self::cell('A' . $r, '', self::TEXT_RIGHT) : self::number('A' . $r, (float) ($line['serial'] ?? 0), self::TEXT_RIGHT)];
            if ($span > 1) {
                $merges[] = 'A' . $r . ':A' . ($r + $span - 1);
            }
            $c = 1;
            foreach ($columns as $key => $column) {
                $isMerged = in_array($key, $merged, true);
                $rows[$r][] = $span === 0 && $isMerged
                    ? self::cell(self::column($c) . $r, '', self::TEXT_LINE)
                    : $put($c, $r, $line['values'][$key] ?? null, $column['type'], false);
                if ($span > 1 && $isMerged) {
                    $merges[] = self::column($c) . $r . ':' . self::column($c) . ($r + $span - 1);
                }
                $c++;
            }
        }
        $r++;
        $rows[$r] = $sumRow($r, 'Grand Total (' . $result['row_count'] . ' records)', $result['totals']);

        // The filters may need more than one line in their half of the sheet.
        $heights[3] = 13 * max(1, (int) ceil(mb_strlen($header['scope']) / max(20, array_sum($widths) / 2)));

        return self::zip($rows, $merges, $heights, $widths, $headRow, $header['sheet'], self::page($header));
    }

    /** Company and month merged across the table, then the filter (left half) and Printed On (right half). */
    private static function titleRows(int $count, array $header): array
    {
        $last = self::column($count - 1);
        $half = max(0, intdiv($count, 2) - 1);
        $rows = [
            1 => [self::cell('A1', $header['company'], self::COMPANY)],
            2 => [self::cell('A2', $header['title'], self::TITLE)],
            3 => [self::cell('A3', $header['scope'], self::NOTE), self::cell(self::column($half + 1) . '3', $header['printed'], self::NOTE_RIGHT)],
        ];
        $merges = ['A1:' . $last . '1', 'A2:' . $last . '2', 'A3:' . self::column($half) . '3', self::column($half + 1) . '3:' . $last . '3'];

        return [$rows, $merges, [1 => 30, 2 => 21]];
    }

    /** Text of a value as shown (no HTML); "-" stays as it is. */
    public static function plain($value): string
    {
        return trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES, 'UTF-8'));
    }

    private static function cell(string $ref, string $text, int $style): string
    {
        if ($text === '') {
            return '<c r="' . $ref . '" s="' . $style . '"/>';
        }

        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . self::escape($text) . '</t></is></c>';
    }

    private static function number(string $ref, float $value, int $style): string
    {
        return '<c r="' . $ref . '" s="' . $style . '"><v>' . $value . '</v></c>';
    }

    private static function zip(array $rows, array $merges, array $heights, array $widths, int $freezeRow, string $sheetName, array $page): string
    {
        $sheetData = '';
        ksort($rows);
        foreach ($rows as $r => $cells) {
            $sheetData .= '<row r="' . $r . '"' . (isset($heights[$r]) ? ' ht="' . $heights[$r] . '" customHeight="1"' : '') . '>' . implode('', $cells) . '</row>';
        }
        $cols = '';
        foreach ($widths as $c => $width) {
            $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $width . '" customWidth="1"/>';
        }
        $mergeXml = '<mergeCells count="' . count($merges) . '">' . implode('', array_map(function ($range) {
            return '<mergeCell ref="' . $range . '"/>';
        }, $merges)) . '</mergeCells>';
        // The headings stay in view while scrolling, like the sticky header on screen.
        $pane = '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $freezeRow . '" topLeftCell="A' . ($freezeRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            // Printed one page wide (as many pages down as needed), like the PDF.
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . $pane . '<cols>' . $cols . '</cols><sheetData>' . $sheetData . '</sheetData>' . $mergeXml
            . '<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.2" footer="0.2"/>'
            . '<pageSetup orientation="' . $page['orientation'] . '" paperSize="' . $page['size'] . '" fitToWidth="1" fitToHeight="0"/>'
            . '<headerFooter><oddFooter>&amp;RPage &amp;P of &amp;N</oddFooter></headerFooter></worksheet>';

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::escape(mb_substr($sheetName, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        return $path;
    }

    private static function styles(): string
    {
        // Fonts: 0 normal, 1 bold, 2 company (big bold), 3 title (bold), 4 small grey.
        $fonts = '<fonts count="5"><font><sz val="10"/><name val="Arial"/></font><font><b/><sz val="10"/><name val="Arial"/></font>'
            . '<font><b/><sz val="16"/><name val="Arial"/></font><font><b/><sz val="12"/><name val="Arial"/></font>'
            . '<font><sz val="9"/><color rgb="FF555555"/><name val="Arial"/></font></fonts>';
        // Fills: 0 none, 1 gray125 (required), 2 heading grey (as the print), 3 total grey.
        $fills = '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F1F1"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF7F7F7"/><bgColor indexed="64"/></patternFill></fill></fills>';
        $line = '<left style="thin"><color rgb="FF999999"/></left><right style="thin"><color rgb="FF999999"/></right>'
            . '<top style="thin"><color rgb="FF999999"/></top><bottom style="thin"><color rgb="FF999999"/></bottom><diagonal/>';
        $borders = '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>' . $line . '</border></borders>';
        $xf = function (int $font, int $fill, int $border, string $horizontal, string $vertical = 'top', int $numFmt = 0, bool $wrap = true) {
            return '<xf numFmtId="' . $numFmt . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" applyFont="1" applyFill="1" applyBorder="1"'
                . ($numFmt ? ' applyNumberFormat="1"' : '') . ' applyAlignment="1"><alignment horizontal="' . $horizontal . '" vertical="' . $vertical . '"' . ($wrap ? ' wrapText="1"' : '') . '/></xf>';
        };
        $cellXfs = [
            self::NORMAL => '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>',
            self::COMPANY => $xf(2, 0, 0, 'center', 'center'),
            self::TITLE => $xf(3, 0, 0, 'center', 'center'),
            self::NOTE => $xf(4, 0, 0, 'left', 'center'),
            self::NOTE_RIGHT => $xf(4, 0, 0, 'right', 'center'),
            self::HEAD => $xf(1, 2, 1, 'left'),
            self::HEAD_RIGHT => $xf(1, 2, 1, 'right'),
            self::BAND => $xf(1, 2, 1, 'center', 'center'),
            self::TEXT => $xf(0, 0, 1, 'left'),
            self::TEXT_RIGHT => $xf(0, 0, 1, 'right'),
            self::NUMBER => $xf(0, 0, 1, 'right', 'top', 4),
            self::TOTAL => $xf(1, 3, 1, 'left'),
            self::TOTAL_RIGHT => $xf(1, 3, 1, 'right'),
            self::TOTAL_NUMBER => $xf(1, 3, 1, 'right', 'top', 4),
            self::DAYS => $xf(0, 0, 1, 'right', 'top', 164),
            self::TOTAL_DAYS => $xf(1, 3, 1, 'right', 'top', 164),
            // One value per column: text on one line (the column is made wide enough).
            self::TEXT_LINE => $xf(0, 0, 1, 'left', 'top', 0, false),
            self::TOTAL_LINE => $xf(1, 3, 1, 'left', 'top', 0, false),
        ];
        ksort($cellXfs);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            // 164: days with one decimal (30.0, 0.5).
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="0.0"/></numFmts>'
            . $fonts . $fills . $borders
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . count($cellXfs) . '">' . implode('', $cellXfs) . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /** The page picked beside Print, as Excel numbers it (A4 landscape unless another was picked). */
    private static function page(array $header): array
    {
        return [
            'size' => ['a4' => 9, 'a3' => 8, 'a5' => 11, 'letter' => 1, 'legal' => 5][$header['paper'] ?? 'a4'] ?? 9,
            'orientation' => ($header['orientation'] ?? null) === 'portrait' ? 'portrait' : 'landscape',
        ];
    }

    /** 0 -> A, 25 -> Z, 26 -> AA */
    private static function column(int $index): string
    {
        $name = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + ($index - 1) % 26) . $name;
        }

        return $name;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
