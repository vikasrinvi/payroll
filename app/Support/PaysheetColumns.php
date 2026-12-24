<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Columns of the payroll-run paysheet (the old system's layout), used by the run view, its
 * print and the CSV / PDF downloads so all of them show the same columns in the same order.
 *
 * key => [headings (one under the other), shown by default, right-aligned,
 *         lines(line, index) for an employee, total lines, headings are separate fields]
 * "Separate fields" (e.g. Pres / EL / CL) become one CSV column each; otherwise the headings
 * are one wrapped label (e.g. "Total / Deduct.") and the CSV has a single column.
 */
class PaysheetColumns
{
    /** Long words of head names shortened on the sheet (e.g. Telephone Allowance → Phone Allow.). */
    private const SHORT_WORDS = ['Telephone' => 'Phone', 'Performance' => 'Perform.', 'Allowance' => 'Allow.', 'Reimbursement' => 'Reimb.',
        'Electricity' => 'Elec.', 'Charges' => 'Chg.', 'Conveyance' => 'Conv.', 'Special' => 'Spl'];

    /** A heading over several columns, like the payslip's Earnings / Deductions: column key => heading. */
    private const BANDS = ['earn' => 'Earnings', 'gross' => 'Earnings', 'pf_wage' => 'Contribution & Deductions', 'pf' => 'Contribution & Deductions',
        'statutory' => 'Contribution & Deductions', 'other' => 'Contribution & Deductions', 'total' => 'Contribution & Deductions'];

    /**
     * The columns in runs: [heading or '' , [keys]]; neighbouring columns with the same band heading
     * share one heading above them; the others have none (their own heading takes both header rows).
     */
    public static function bands(array $keys): array
    {
        $bands = [];
        foreach ($keys as $key) {
            $label = self::BANDS[$key] ?? '';
            $last = count($bands) - 1;
            if ($label !== '' && $last >= 0 && $bands[$last][0] === $label) {
                $bands[$last][1][] = $key;
            } else {
                $bands[] = [$label, [$key]];
            }
        }

        return $bands;
    }

    /** A letter heading such as (A) or (A-B) under GROSS / Total Deduct. / Net Payable, shown centred. */
    public static function isMark(string $heading): bool
    {
        return (bool) preg_match('/^\([A-Z-]+\)$/', $heading);
    }

    public static function shortName(string $name): string
    {
        return str_ireplace(array_keys(self::SHORT_WORDS), array_values(self::SHORT_WORDS), $name);
    }

    public static function groups(Collection $sheet, array $totals, array $leaveCodes): array
    {
        $money = function ($value) {
            return Money::format($value);
        };
        // Lines are plain text (escaped) unless built as HTML here on purpose.
        $html = function (string $markup) {
            return new HtmlString($markup);
        };
        $days = function ($value) {
            return number_format((float) $value, 1);
        };
        $rateKeys = array_keys($sheet->first()['rates'] ?? []);
        $earnKeys = array_keys($sheet->first()['earn'] ?? []);
        // With Paysheet details each Deduct head has its own line (see PaysheetRepository::forRun).
        $deductKeys = array_keys($sheet->first()['deduct'] ?? []);
        $rateLabels = ['Other' => 'Other Allow.'];
        $earnLabels = ['Basic' => 'Basic Earn', 'DA' => 'D A Earn', 'HRA' => 'HRA Earn', 'Conv.' => 'Conv. Earn', 'Other' => 'Other Allow.'];
        $label = function (array $labels) {
            return function ($key) use ($labels) { return $labels[$key] ?? $key; };
        };

        return [
            // Several months on one sheet (Payroll Reports → Salary Register as a paysheet): the month and year here.
            'sl' => isset($sheet->first()['month_label']) ? [['Month'], true, false,
                function ($l) { return [$l['month_label']]; }, null, false]
            : [['SL', 'No.'], true, false,
                // 1, 2, 3… in the sheet's order (sequence number first), not the stored number.
                function ($l, $i) { return [$i + 1]; }, null, false],
            'employee' => [['UAN', 'ESIC No.', 'Emp. PF No.', 'Emp Name', 'Designation', 'Department'], true, false,
                function ($l) use ($html) {
                    $e = $l['employee'];

                    return [optional($e)->uan_number ?: '-', optional($e)->esic_ip_number ?: '-', optional($e)->pf_member_id ?: '-',
                        $html('<strong>' . e(strtoupper((string) optional($e)->name)) . '</strong> <span class="text-muted">(' . e(optional($e)->employee_code) . ')</span>'),
                        strtoupper((string) (optional($e)->designation ?: '-')), optional(optional($e)->department)->name ?: '-'];
                }, null, true],
            // Last: P Days, the days the salary is paid for.
            'days' => [array_merge(['Pres'], $leaveCodes, ['Abs', 'P Days']), true, true,
                function ($l) use ($days, $leaveCodes) {
                    return array_merge([$days($l['present'])], array_map(function ($code) use ($l, $days) { return $days($l['leaves'][$code] ?? 0); }, $leaveCodes),
                        [$days($l['absent']), $days($l['row']->payable_days)]);
                }, null, true],
            'rates' => [array_map($label($rateLabels), $rateKeys), true, true,
                function ($l) use ($money) { return array_map($money, array_values($l['rates'])); },
                array_map(function ($key) use ($totals, $money) { return $money($totals['rates:' . $key] ?? 0); }, $rateKeys), true],
            'earn' => [array_map($label($earnLabels), $earnKeys), true, true,
                function ($l) use ($money) { return array_map($money, array_values($l['earn'])); },
                array_map(function ($key) use ($totals, $money) { return $money($totals['earn:' . $key] ?? 0); }, $earnKeys), true],
            'gross' => [['GROSS', '(A)'], true, true,
                function ($l) use ($money, $html) { return [$html('<strong>' . e($money($l['gross'])) . '</strong>')]; }, [$money($totals['gross'])], false],
            // PF in two columns: the wage it was cut on, then the PF.
            'pf_wage' => [['PF Wages'], true, true,
                function ($l) use ($money) { return [$money($l['pf_wage'] ?? 0)]; }, [$money($totals['pf_wage'] ?? 0)], false],
            'pf' => [['PF'], true, true,
                function ($l) use ($money) { return [$money($l['pf'])]; }, [$money($totals['pf'])], false],
            'statutory' => [['Income Tax', 'ESIC'], true, true,
                function ($l) use ($money) { return [$money($l['tds']), $money($l['esic'])]; },
                [$money($totals['tds']), $money($totals['esic'])], true],
            'other' => $deductKeys ? [array_map([self::class, 'shortName'], $deductKeys), true, true,
                function ($l) use ($money) { return array_map($money, array_values($l['deduct'])); },
                array_map(function ($key) use ($totals, $money) { return $money($totals['deduct:' . $key] ?? 0); }, $deductKeys), true]
            // Without details: the advance and every Deduct head but PF / ESIC / TDS as one amount (Less Other on the payslip).
            : [['Other', 'Deductions'], true, true,
                function ($l) use ($money) { return [$money(array_sum($l['other_deductions']))]; }, [$money($totals['other'])], false],
            'total' => [['Total', 'Deduct.', '(B)'], true, true,
                function ($l) use ($money) { return [$money($l['total_deductions'])]; }, [$money($totals['deductions'])], false],
            'net' => [['Net', 'Payable', '(A-B)'], true, true,
                function ($l) use ($money, $html) { return [$html('<strong>' . e($money($l['net'])) . '</strong>')]; }, [$money($totals['net'])], false],
            // Add-ons (not on the paysheet): tick them in Columns. Remark stays the last column after them.
            'salary' => [['Paid days', 'Monthly salary'], false, true,
                function ($l) use ($days, $money) {
                    return [$days($l['row']->payable_days) . ' / ' . $days((float) $l['row']->payable_days + (float) $l['row']->lop_days), $money($l['monthly'])];
                }, ['', $money($totals['monthly'])], true],
            'status' => [['Status'], false, false,
                function ($l) use ($html) {
                    $paid = $l['row']->status === PayrollConstants::PAYROLL_PAID;
                    [$label, $colour] = $paid ? ['Transferred', 'success'] : ($l['row']->isUntransferred() ? ['Untransferred', 'danger'] : ['Draft', 'warning']);

                    return [$html('<span class="badge bg-label-' . $colour . '">' . $label . '</span>')];
                }, null, false],
            'bank' => [['Bank', 'Account No.', 'IFSC'], false, false,
                function ($l) {
                    $e = $l['employee'];

                    return [optional($e)->bank_name ?: '-', optional($e)->bank_account_number ?: '-', optional($e)->bank_ifsc ?: '-'];
                }, null, true],
            // Always the last column, whatever add-ons are ticked.
            'sign' => [['Remark'], true, false, function () { return ['']; }, null, false],
        ];
    }

    /**
     * The sheet in the order sorted on screen by a heading: $sort = "column:line:asc|desc" (e.g. "net:0:desc").
     * Amounts compare as numbers, words as text; an empty value goes last. Unknown or empty $sort = as it is.
     */
    public static function sorted(array $groups, Collection $sheet, ?string $sort): Collection
    {
        [$key, $line, $direction] = array_pad(explode(':', (string) $sort), 3, null);
        if (! isset($groups[$key]) || ! ctype_digit((string) $line)) {
            return $sheet;
        }
        $sign = $direction === 'desc' ? -1 : 1;
        $values = $sheet->values()->map(function ($row, $index) use ($groups, $key, $line) {
            $text = trim(html_entity_decode(strip_tags((string) ($groups[$key][3]($row, $index)[(int) $line] ?? '')), ENT_QUOTES, 'UTF-8'));
            $text = $text === '-' ? '' : $text;
            $plain = str_replace([',', '₹', ' '], '', $text);

            return ['row' => $row, 'position' => $index, 'text' => $text, 'number' => is_numeric($plain) ? (float) $plain : null];
        });
        $numeric = $values->every(function ($value) {
            return $value['text'] === '' || $value['number'] !== null;
        });

        return $values->sort(function ($a, $b) use ($numeric, $sign) {
            if ($a['text'] === '' || $b['text'] === '') {
                return $a['text'] === $b['text'] ? $a['position'] <=> $b['position'] : ($a['text'] === '' ? 1 : -1);
            }
            $result = $numeric ? $a['number'] <=> $b['number'] : strnatcasecmp($a['text'], $b['text']);

            return $result ? $result * $sign : $a['position'] <=> $b['position'];
        })->pluck('row')->values();
    }

    /** "TOTAL (12 employees)"; with several months on one sheet "TOTAL (2 employees, 6 lines)" (a line = one month's salary). */
    public static function totalLabel(Collection $sheet): string
    {
        $employees = $sheet->map(function ($line) {
            return optional($line['employee'])->id;
        })->unique()->count();
        if (! isset($sheet->first()['month_label'])) {
            return 'TOTAL (' . $sheet->count() . ' employees)';
        }

        return 'TOTAL (' . $employees . ' ' . ($employees === 1 ? 'employee' : 'employees') . ', ' . $sheet->count() . ' ' . ($sheet->count() === 1 ? 'line' : 'lines') . ')';
    }

    /** Columns whose lines can be hidden one by one (several separate values, e.g. Basic / DA / Other Allow.). */
    public static function hasLines(array $group): bool
    {
        return ! empty($group[5]) && count($group[0]) > 1;
    }

    /**
     * The groups without the lines hidden in Columns: $hide = "rates:1,employee:0" (column key : line number).
     * A column with every line hidden is left out. Screen, Print, PDF, Excel and CSV use the result alike.
     */
    public static function withoutLines(array $groups, ?string $hide): array
    {
        $hidden = [];
        foreach (array_filter(explode(',', (string) $hide)) as $pair) {
            [$key, $index] = array_pad(explode(':', $pair, 2), 2, null);
            if (isset($groups[$key]) && self::hasLines($groups[$key]) && ctype_digit((string) $index)) {
                $hidden[$key][(int) $index] = true;
            }
        }
        foreach ($hidden as $key => $indexes) {
            [$headings, $shown, $right, $lines, $totalLines, $fields] = $groups[$key];
            $keep = array_values(array_diff(array_keys($headings), array_keys($indexes)));
            if (! $keep) {
                unset($groups[$key]);
                continue;
            }
            $pick = function (?array $values) use ($keep) {
                return $values === null ? null : array_map(function ($index) use ($values) { return $values[$index] ?? ''; }, $keep);
            };
            $groups[$key] = [$pick($headings), $shown, $right, function ($line, $index) use ($lines, $pick) {
                return $pick($lines($line, $index));
            }, $pick($totalLines), $fields];
        }

        return $groups;
    }

    /** The chosen column keys (comma list from the page), or the paysheet columns by default. */
    public static function chosen(array $groups, ?string $cols): array
    {
        $picked = array_values(array_intersect(array_keys($groups), array_filter(explode(',', (string) $cols))));

        return $picked ?: array_keys(array_filter($groups, function ($group) { return $group[1]; }));
    }

    /** CSV lines: one column per field, plain text; amounts without thousands commas (Excel sums them). */
    public static function csvRows(array $groups, array $keys, Collection $sheet): array
    {
        $plain = function ($value) {
            $text = trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES, 'UTF-8'));
            if ($text === '-') {
                return '';
            }

            return preg_match('/^-?\d{1,3}(,\d{2,3})+(\.\d+)?$/', $text) ? str_replace(',', '', $text) : $text;
        };
        $keys = array_values(array_diff($keys, ['sign']));
        $header = [];
        foreach ($keys as $key) {
            [$headings, , , , , $fields] = $groups[$key];
            $header = array_merge($header, $fields ? $headings : [implode(' ', $headings)]);
        }
        $cells = function (string $key, array $lines) use ($groups, $plain) {
            [$headings, , , , , $fields] = $groups[$key];
            $lines = array_map($plain, $lines);
            if (! $fields) {
                return [implode('; ', array_filter($lines, 'strlen'))];
            }

            return array_map(function ($index) use ($lines) { return $lines[$index] ?? ''; }, array_keys($headings));
        };

        // The band headings (Earnings…) in a row above, at the first column of their columns.
        $bandRow = [];
        foreach (self::bands($keys) as [$label, $bandKeys]) {
            foreach ($bandKeys as $position => $key) {
                [$headings, , , , , $fields] = $groups[$key];
                // As many cells as the header gives this column (none for a column without headings).
                $width = $fields ? count($headings) : 1;
                if ($width > 0) {
                    $bandRow = array_merge($bandRow, [$position === 0 ? $label : ''], array_fill(0, $width - 1, ''));
                }
            }
        }
        $rows = array_filter($bandRow, 'strlen') ? [$bandRow, $header] : [$header];
        foreach ($sheet->values() as $index => $line) {
            $row = [];
            foreach ($keys as $key) {
                $row = array_merge($row, $cells($key, $groups[$key][3]($line, $index)));
            }
            $rows[] = $row;
        }
        $total = [];
        foreach ($keys as $key) {
            $lines = $key === 'employee' ? [self::totalLabel($sheet)] : ($groups[$key][4] ?? []);
            $total = array_merge($total, $cells($key, $lines));
        }
        $rows[] = $total;

        return $rows;
    }
}
