<?php

namespace App\Services;

use App\Models\SalaryHead;
use App\Repositories\SalaryMasterRepository;
use Carbon\Carbon;

/**
 * Quick Salary: checks the changed rows like Add Salary does (amounts, dates, a Basic) and saves the right ones
 * together; the wrong ones are listed so they stay on the page to be fixed.
 */
class QuickSalarySaver
{
    private SalaryMasterRepository $salaryMasters;

    public function __construct(SalaryMasterRepository $salaryMasters)
    {
        $this->salaryMasters = $salaryMasters;
    }

    /**
     * @param  array  $rows  employee id => ['from' => row date or '', 'cells' => [head id => ['value', 'type']]]
     * @param  Carbon|null  $allFrom  the Effective From above, for rows without their own
     * @return array ['saved' => rows saved, 'problems' => what is wrong with the others]
     */
    public function save(array $rows, ?Carbon $allFrom): array
    {
        $lastDay = Carbon::today()->addYears(2);
        ['heads' => $heads, 'employees' => $employees] = $this->salaryMasters->quickSaveLookups(array_keys($rows));
        $basic = $heads->firstWhere('code', SalaryHead::BASIC);

        $problems = [];
        $clean = [];
        foreach ($rows as $employeeId => $row) {
            $employee = $employees->get((int) $employeeId);
            $cells = is_array($row) ? (array) ($row['cells'] ?? []) : [];
            if (! $employee || ! $cells) {
                continue;
            }
            $rates = [];
            foreach ($cells as $headId => $cell) {
                if (! $heads->has((int) $headId) || ! is_array($cell)) {
                    continue;
                }
                // A head for other Employee Categories only is not given to this employee.
                if (! $heads[(int) $headId]->appliesToCategory($employee->employee_category_id)) {
                    if ((string) ($cell['value'] ?? '') !== '') {
                        $problems[] = __('messages.salary_master.head_other_category', ['head' => $heads[(int) $headId]->name]) . ' (' . $employee->name . ')';
                    }
                    continue;
                }
                $value = $cell['value'] ?? '';
                $type = ($cell['type'] ?? 'amount') === 'percent' && (int) $headId !== $basic->id ? 'percent' : 'amount';
                if ($value !== '' && $value !== null && (! is_numeric($value) || $value < 0 || $value > 9999999 || ($type === 'percent' && $value > 100))) {
                    $problems[] = __('messages.salary_master.quick_bad_amount', ['name' => $employee->name, 'head' => $heads[(int) $headId]->name]);
                    continue;
                }
                $rates[(int) $headId] = ['value' => $value, 'type' => $type];
            }
            if (! $rates) {
                continue;
            }

            // The row's own date, or the one above for all rows.
            $own = trim((string) ($row['from'] ?? ''));
            if ($own !== '' && (strtotime($own) === false || $own < '2000-01-01' || $own > $lastDay->toDateString())) {
                $problems[] = __('messages.salary_master.quick_bad_date', ['name' => $employee->name]);
                continue;
            }
            $from = $own !== '' ? Carbon::parse($own)->startOfDay() : $allFrom;
            if (! $from) {
                $problems[] = __('messages.salary_master.quick_date_needed', ['name' => $employee->name]);
                continue;
            }
            if ($employee->joining_date && $from->lt($employee->joining_date)) {
                $problems[] = __('messages.salary_master.quick_before_joining', ['name' => $employee->name, 'date' => $employee->joining_date->format('d M Y')]);
                continue;
            }
            // Basic is needed: the one sent, or the one the employee already has.
            $basicAfter = array_key_exists($basic->id, $rates)
                ? (float) $rates[$basic->id]['value']
                : $this->salaryMasters->basicMonthlyOn($employee, $from);
            if ((float) $basicAfter <= 0) {
                $problems[] = __('messages.salary_master.quick_basic_needed', ['name' => $employee->name]);
                continue;
            }
            $clean[$employee->id] = [$from, $rates];
        }

        // One transaction (one commit) for every right row, not one each: quick on a slow disk.
        $this->salaryMasters->saveMany($clean);

        return ['saved' => count($clean), 'problems' => $problems];
    }
}
