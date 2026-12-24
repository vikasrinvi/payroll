<?php

namespace App\Tables;

use App\Models\PayrollRun;
use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;

class PayrollRunsTable extends ServerTable
{
    public function key(): string
    {
        return 'payroll_runs';
    }

    public function permission(): string
    {
        return 'payroll.view';
    }

    protected function query(): Builder
    {
        return PayrollRun::query()
            ->leftJoin('payroll_periods', 'payroll_periods.id', '=', 'payroll_runs.payroll_period_id')
            ->select('payroll_runs.*', 'payroll_periods.period_key')
            ->withCount('employees')
            ->withSum('employees', 'gross_pay')
            ->withSum('employees', 'total_deductions')
            ->withSum('employees', 'net_pay')
            // Days before joining are never earned: left out of gross and deductions, as in the Salary Register.
            ->selectSub(function ($query) {
                $query->from('payroll_items')
                    ->join('payroll_employees', 'payroll_employees.id', '=', 'payroll_items.payroll_employee_id')
                    ->whereColumn('payroll_employees.payroll_run_id', 'payroll_runs.id')
                    ->whereNull('payroll_employees.deleted_at')
                    ->whereNull('payroll_items.deleted_at')
                    ->where('payroll_items.component_name', \App\Models\PayrollEmployee::BEFORE_JOINING);
                \App\Support\CategoryAccess::applyToEmployeeIds($query, 'payroll_employees.employee_id');
                $query->selectRaw('COALESCE(SUM(payroll_items.amount), 0)');
            }, 'before_joining_sum');
    }

    protected function joinedTables(): array
    {
        return ['payroll_runs', 'payroll_periods'];
    }

    public function rowsView(): string
    {
        return 'payroll.partials.run-rows';
    }

    protected function sorts(): array
    {
        return [
            'period' => 'payroll_periods.period_key',
            'run' => 'payroll_runs.id',
            'employees' => 'employees_count',
            'gross' => 'employees_sum_gross_pay',
            'deductions' => 'employees_sum_total_deductions',
            'net' => 'employees_sum_net_pay',
            'status' => 'payroll_runs.status',
        ];
    }

    public function defaultSort(): array
    {
        return ['period', 'desc'];
    }

    protected function searchColumns(): array
    {
        return ['payroll_periods.period_key'];
    }

    public function filters(): array
    {
        return ['status' => ['label' => 'Status', 'options' => PayrollConstants::payrollStatusOptions()]];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        if ($name === 'status') {
            $query->whereIn('payroll_runs.status', array_map('intval', $values));
        }
    }

    public function csvColumns(): array
    {
        return [
            'Month' => function ($r) { return $r->period_key; },
            'Run' => function ($r) { return '#' . $r->id . ' (revision ' . $r->revision . ')'; },
            'Employees' => function ($r) { return $r->employees_count; },
            'Gross' => function ($r) { return round((float) $r->employees_sum_gross_pay - (float) $r->before_joining_sum, 2); },
            'Deductions' => function ($r) { return round((float) $r->employees_sum_total_deductions - (float) $r->before_joining_sum, 2); },
            'Net Pay' => function ($r) { return (float) $r->employees_sum_net_pay; },
            'Status' => function ($r) { return PayrollConstants::payrollStatusLabel($r->status); },
        ];
    }
}
