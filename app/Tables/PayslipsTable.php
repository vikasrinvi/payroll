<?php

namespace App\Tables;

use App\Models\Department;
use App\Models\PayrollEmployee;
use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Payslips (draft and transferred): pick by employee ID range and months, then print many at once. */
class PayslipsTable extends ServerTable
{
    public const KEY = 'payslips';

    public function key(): string
    {
        return self::KEY;
    }

    public function permission(): string
    {
        return 'payslips.view';
    }

    protected function query(): Builder
    {
        // Drafts too, to check a month before it is transferred.
        return PayrollEmployee::query()
            ->join('employees', 'employees.id', '=', 'payroll_employees.employee_id')
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_employees.payroll_run_id')
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payroll_runs.payroll_period_id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->whereNull('payroll_runs.deleted_at')
            ->select('payroll_employees.*', 'employees.employee_code', 'employees.name as employee_name', 'employees.designation',
                'departments.name as department_name', 'payroll_periods.period_key');
    }

    protected function joinedTables(): array
    {
        return ['payroll_employees', 'employees', 'payroll_runs', 'payroll_periods', 'departments'];
    }

    public function rowsView(): string
    {
        return 'payroll.partials.payslip-rows';
    }

    protected function sorts(): array
    {
        return [
            // Sr. No. first (the default order; employees without one last).
            'serial' => 'employees.serial_no',
            // Numbers in their own order (9 before 10), whatever their leading zeros.
            'employee' => 'LPAD(employees.employee_code, 20, \'0\')',
            'name' => 'employees.name',
            'department' => 'departments.name',
            'month' => 'payroll_periods.period_key',
            'net' => 'payroll_employees.net_pay',
            'status' => 'payroll_employees.status',
        ];
    }

    public function defaultSort(): array
    {
        return ['serial', 'asc'];
    }

    protected function searchColumns(): array
    {
        return ['employees.employee_code', 'employees.name', 'employees.designation'];
    }

    public function filters(): array
    {
        return [
            'department' => ['label' => 'Department', 'options' => Department::orderBy('name')->pluck('name', 'id')->all()],
            // Opens with the default category (Office Staff).
            'category' => ['label' => 'Category', 'options' => \App\Support\CategoryFilter::options(), 'default' => \App\Support\CategoryFilter::defaultKeys()],
            'status' => ['label' => 'Status', 'options' => self::statusOptions()],
        ];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        if ($name === 'department') {
            $query->whereIn('employees.department_id', array_map('intval', $values));
        } elseif ($name === 'status') {
            $query->whereIn('payroll_employees.status', array_map('intval', $values));
        } elseif ($name === 'category') {
            \App\Support\CategoryFilter::apply($query, $values);
        }
    }

    /** Draft / Calculated / Transferred, as the Salary Register calls them. */
    public static function statusOptions(): array
    {
        $options = PayrollConstants::payrollStatusOptions();
        $options[PayrollConstants::PAYROLL_PAID] = 'Transferred';

        return $options;
    }

    public function extraFields(): array
    {
        return [
            'employee_id' => ['label' => 'Employee ID', 'type' => 'range', 'fields' => ['code_from' => 'From', 'code_to' => 'To']],
            'month' => ['label' => 'Month', 'type' => 'month_range', 'fields' => ['month_from' => 'From', 'month_to' => 'To']],
        ];
    }

    protected function applyExtra(Builder $query, array $values): void
    {
        foreach (['code_from' => '>=', 'code_to' => '<='] as $name => $operator) {
            if (! isset($values[$name])) {
                continue;
            }
            // 19 and 00019 are the same ID: numbers compare as numbers.
            if (ctype_digit($values[$name])) {
                $query->whereRaw("employees.employee_code REGEXP '^[0-9]+$'")
                    ->whereRaw('CAST(employees.employee_code AS UNSIGNED) ' . $operator . ' ?', [(int) $values[$name]]);
            } else {
                $query->where('employees.employee_code', $operator, $values[$name]);
            }
        }
        if (isset($values['month_from'])) {
            $query->where('payroll_periods.period_key', '>=', $values['month_from']);
        }
        if (isset($values['month_to'])) {
            $query->where('payroll_periods.period_key', '<=', $values['month_to']);
        }
    }

    /** Lines of the visible rows only (for earned gross and real deductions). */
    public function viewData(Collection $rows): array
    {
        (new \Illuminate\Database\Eloquent\Collection($rows->all()))->load('items');

        return [];
    }

    public function csvColumns(): array
    {
        return [
            'Employee ID' => function ($row) { return $row->employee_code; },
            'Name' => function ($row) { return $row->employee_name; },
            'Department' => function ($row) { return $row->department_name; },
            'Designation' => function ($row) { return $row->designation; },
            'Month' => function ($row) { return $row->period_key; },
            'Days Paid' => function ($row) { return (float) $row->payable_days; },
            'Earned Gross' => function ($row) { return $row->paidGross(); },
            'Deductions' => function ($row) { return $row->realDeductions(); },
            'Net Pay' => function ($row) { return (float) $row->net_pay; },
            'Status' => function ($row) { return self::statusOptions()[$row->status] ?? ''; },
        ];
    }
}
