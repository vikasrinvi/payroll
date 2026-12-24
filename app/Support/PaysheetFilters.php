<?php

namespace App\Support;

use App\Models\PayrollEmployee;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The Paysheet's Filters form (on top of the Emp. Code range and Employee Category): department,
 * designation, grade, bank, payment mode, PF, ESIC, salary status, joining dates and net pay, and the
 * Search box (any word of the employee's details or amounts). The same filters reach the screen, Print, PDF and CSV (query names f_*).
 */
class PaysheetFilters
{
    public const KEYS = ['f_dept', 'f_desig', 'f_grade', 'f_bank', 'f_pay', 'f_pf', 'f_esic', 'f_state', 'f_joined_from', 'f_joined_to', 'f_net_min', 'f_net_max', 'f_search'];

    /** Clean filters from the request / a task payload ('' = not used). */
    public static function fromInput(array $input): array
    {
        $text = function ($key) use ($input) {
            return mb_substr(trim((string) ($input[$key] ?? '')), 0, 120);
        };
        $date = function ($key) use ($text) {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) ? $text($key) : '';
        };
        $number = function ($key) use ($text) {
            return is_numeric($text($key)) ? (string) (float) $text($key) : '';
        };
        $pick = function ($key, array $allowed) use ($text) {
            return in_array($text($key), $allowed, true) ? $text($key) : '';
        };

        return [
            'f_dept' => $text('f_dept'),
            'f_desig' => $text('f_desig'),
            'f_grade' => $text('f_grade'),
            'f_bank' => $text('f_bank'),
            'f_pay' => $pick('f_pay', array_map('strval', array_keys(PayrollConstants::paymentModeOptions()))),
            'f_pf' => $pick('f_pf', ['yes', 'no']),
            'f_esic' => $pick('f_esic', ['yes', 'no']),
            'f_state' => $pick('f_state', ['draft', 'transferred']),
            'f_joined_from' => $date('f_joined_from'),
            'f_joined_to' => $date('f_joined_to'),
            'f_net_min' => $number('f_net_min'),
            'f_net_max' => $number('f_net_max'),
            'f_search' => $text('f_search'),
        ];
    }

    /** Only the filters in use, for links / task payloads. */
    public static function used(array $filters): array
    {
        return array_filter($filters, function ($value) {
            return $value !== '' && $value !== null;
        });
    }

    /** Does a salary row pass every filter in use? $pf / $esic: what was cut in that salary. */
    public static function matches(PayrollEmployee $row, array $filters, float $pf, float $esic): bool
    {
        $employee = $row->employee;
        if (! $employee) {
            return ! self::used($filters);
        }
        $is = function ($key, $value) use ($filters) {
            return $filters[$key] === '' || (string) $value === $filters[$key];
        };
        $joined = optional($employee->joining_date)->toDateString();
        $net = (float) $row->net_pay;

        return self::found($row, $filters['f_search'])
            && $is('f_dept', $employee->department_id)
            && $is('f_desig', $employee->designation)
            && $is('f_grade', $employee->grade_id)
            && $is('f_bank', BankName::group($employee->bank_name, $employee->bank_ifsc) ?? '-')
            && $is('f_pay', $employee->payment_mode ?: PayrollConstants::PAYMENT_BANK)
            && ($filters['f_pf'] === '' || ($pf > 0) === ($filters['f_pf'] === 'yes'))
            && ($filters['f_esic'] === '' || ($esic > 0) === ($filters['f_esic'] === 'yes'))
            && ($filters['f_state'] === '' || ((int) $row->status === PayrollConstants::PAYROLL_PAID) === ($filters['f_state'] === 'transferred'))
            && ($filters['f_joined_from'] === '' || ($joined && $joined >= $filters['f_joined_from']))
            && ($filters['f_joined_to'] === '' || ($joined && $joined <= $filters['f_joined_to']))
            && ($filters['f_net_min'] === '' || $net >= (float) $filters['f_net_min'])
            && ($filters['f_net_max'] === '' || $net <= (float) $filters['f_net_max']);
    }

    /** Every word typed is somewhere in the employee's details or amounts ("hdfc ramesh", "36,500"). */
    private static function found(PayrollEmployee $row, string $search): bool
    {
        if ($search === '') {
            return true;
        }
        $employee = $row->employee;
        $text = mb_strtolower(implode(' ', [
            $employee->employee_code, $employee->name, $employee->father_name, $employee->designation,
            optional($employee->department)->name, optional($employee->grade)->name, optional($employee->category)->name,
            $employee->uan_number, $employee->pf_member_id, $employee->esic_ip_number, $employee->pan_number,
            $employee->bank_name, $employee->bank_account_number, $employee->bank_ifsc, $employee->email, $employee->mobile,
            number_format((float) $row->net_pay, 2, '.', ''), number_format((float) $row->gross_pay, 2, '.', ''),
        ]));
        foreach (preg_split('/\s+/', mb_strtolower(str_replace(',', '', $search))) as $word) {
            if (mb_strpos($text, $word) === false) {
                return false;
            }
        }

        return true;
    }

    /** Choices of the select boxes, from the employees of this run (only what exists there). */
    public static function options(Collection $rows): array
    {
        $employees = $rows->pluck('employee')->filter();
        $sorted = function (Collection $pairs) {
            return $pairs->filter(function ($label, $key) {
                return $key !== '' && $label !== null && $label !== '';
            })->sort(function ($a, $b) {
                return strnatcasecmp($a, $b);
            })->all();
        };
        $grades = \App\Models\Grade::withTrashed()->whereIn('id', $employees->pluck('grade_id')->filter()->unique())->pluck('name', 'id');

        return [
            'f_dept' => $sorted($employees->mapWithKeys(function ($employee) {
                return [(string) $employee->department_id => optional($employee->department)->name];
            })),
            'f_desig' => $sorted($employees->mapWithKeys(function ($employee) {
                return [(string) $employee->designation => $employee->designation];
            })),
            'f_grade' => $sorted($grades->mapWithKeys(function ($name, $id) {
                return [(string) $id => $name];
            })),
            'f_bank' => $sorted($employees->mapWithKeys(function ($employee) {
                $bank = BankName::group($employee->bank_name, $employee->bank_ifsc);

                return [$bank ?? '-' => $bank ?? 'No bank'];
            })),
            'f_pay' => PayrollConstants::paymentModeOptions(),
        ];
    }

    /** "Bank: HDFC · PF: deducted…" for the sheet's scope line (Print / PDF header when a filter is used). */
    public static function describe(array $filters, array $options): string
    {
        $labels = ['f_dept' => 'Department', 'f_desig' => 'Designation', 'f_grade' => 'Grade', 'f_bank' => 'Bank', 'f_pay' => 'Payment'];
        $parts = $filters['f_search'] !== '' ? ['Search: ' . $filters['f_search']] : [];
        foreach ($labels as $key => $label) {
            if ($filters[$key] !== '') {
                $parts[] = $label . ': ' . ($options[$key][$filters[$key]] ?? $filters[$key]);
            }
        }
        foreach (['f_pf' => 'PF', 'f_esic' => 'ESIC'] as $key => $label) {
            if ($filters[$key] !== '') {
                $parts[] = $label . ': ' . ($filters[$key] === 'yes' ? 'deducted' : 'not deducted');
            }
        }
        if ($filters['f_state'] !== '') {
            $parts[] = $filters['f_state'] === 'transferred' ? 'Transferred' : 'Draft';
        }
        if ($filters['f_joined_from'] !== '' || $filters['f_joined_to'] !== '') {
            $format = function ($date) {
                return $date !== '' ? Carbon::parse($date)->format('d M Y') : '…';
            };
            $parts[] = 'Joined ' . $format($filters['f_joined_from']) . ' – ' . $format($filters['f_joined_to']);
        }
        if ($filters['f_net_min'] !== '' || $filters['f_net_max'] !== '') {
            $parts[] = 'Net pay ' . ($filters['f_net_min'] !== '' ? Money::format($filters['f_net_min']) : '0') . ' – ' . ($filters['f_net_max'] !== '' ? Money::format($filters['f_net_max']) : 'any');
        }

        return implode(' · ', $parts);
    }
}
