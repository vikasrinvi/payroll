<?php

namespace App\Reports\Datasets;

use App\Models\SalaryAdjustment;
use App\Reports\ReportDataset;
use App\Support\PayrollConstants;
use Illuminate\Support\Collection;

/**
 * Corrections of transferred salaries: paid too much (recovered from a later salary) or too little
 * (paid as arrears), by the month they are settled in.
 */
class SalaryCorrectionsDataset extends ReportDataset
{
    public const RECOVERY = 'Recovery (overpaid)';
    public const ARREARS = 'Arrears (underpaid)';

    public function key(): string
    {
        return 'salary_corrections';
    }

    public function label(): string
    {
        return 'Salary Corrections (Overpaid / Underpaid)';
    }

    public function description(): string
    {
        return 'Transferred salaries found too high (recovered from a later salary) or too low (paid as arrears), by the month they are settled in.';
    }

    public function icon(): string
    {
        return 'ti ti-arrows-exchange';
    }

    public function period(): ?string
    {
        return 'month_range';
    }

    public function periodLabel(): string
    {
        return 'Settled in month';
    }

    public function defaultSort(): array
    {
        return ['apply_month', 'asc'];
    }

    public function columns(): array
    {
        return $this->employeeColumns() + [
            'correction_type' => self::col('Type', 'text', true, 'Correction'),
            'from_month' => self::col('Salary Month Corrected', 'month', true, 'Correction'),
            'apply_month' => self::col('Settled In', 'month', true, 'Correction'),
            'amount' => self::col('Amount', 'money', true, 'Correction'),
            'reason' => self::col('Reason', 'text', true, 'Correction'),
            'made_by' => self::col('Made By', 'text', false, 'Correction'),
            'settled' => self::col('Settled (salary transferred)', 'yesno', true, 'Correction'),
        ];
    }

    public function rows(array $params): Collection
    {
        $ids = $this->employeeIds($params);

        return SalaryAdjustment::with(['employee.department', 'employee.category', 'payrollEmployee', 'creator'])
            ->whereBetween('apply_month', [$params['month_from'], $params['month_to']])
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIn('employee_id', $ids ?: [0]);
            })
            ->get()
            ->map(function (SalaryAdjustment $adjustment) {
                return $this->employeeValues($adjustment->employee) + [
                    'correction_type' => $adjustment->amount < 0 ? self::RECOVERY : self::ARREARS,
                    'from_month' => $adjustment->from_month,
                    'apply_month' => $adjustment->apply_month,
                    // Always shown as a positive amount; the type says which way it goes.
                    'amount' => round(abs((float) $adjustment->amount), 2),
                    'reason' => $adjustment->reason,
                    'made_by' => $adjustment->is_auto ? 'System' : optional($adjustment->creator)->name,
                    'settled' => (int) optional($adjustment->payrollEmployee)->status === PayrollConstants::PAYROLL_PAID,
                ];
            })
            ->values();
    }
}
