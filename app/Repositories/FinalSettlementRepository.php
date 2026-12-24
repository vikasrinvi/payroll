<?php

namespace App\Repositories;

use App\Models\Employee;
use App\Models\FinalSettlement;
use App\Models\PayrollEmployee;
use App\Support\PayrollConstants;
use Carbon\Carbon;

/** What the Full & Final pages list: employees leaving, their settlements and salaries not yet transferred. */
class FinalSettlementRepository
{
    /** Employees separated or serving notice, newest leaving first, with their latest settlement. */
    public function listData(): array
    {
        $employees = Employee::with('department')
            ->whereIn('status', [PayrollConstants::EMPLOYEE_SEPARATED, PayrollConstants::EMPLOYEE_ON_NOTICE])
            ->orderByDesc('separation_date')
            ->orderBySerial()
            ->get();
        $settlements = FinalSettlement::whereIn('employee_id', $employees->pluck('id'))->latest('id')->get()->unique('employee_id')->keyBy('employee_id');

        return compact('employees', 'settlements');
    }

    /** Months ("Sep 2026") whose salary of the employee is not transferred yet. */
    public function pendingSalaryMonths(Employee $employee): array
    {
        return PayrollEmployee::with('run.period')->where('employee_id', $employee->id)
            ->where('status', '!=', PayrollConstants::PAYROLL_PAID)->get()
            ->map(function (PayrollEmployee $row) {
                return Carbon::createFromFormat('Y-m', $row->run->period->period_key)->format('M Y');
            })->unique()->values()->all();
    }
}
