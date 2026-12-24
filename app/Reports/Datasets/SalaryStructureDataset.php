<?php

namespace App\Reports\Datasets;

use App\Models\Employee;
use App\Models\SalaryHead;
use App\Reports\ReportDataset;
use App\Support\SalaryStructure;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Salary structure of every employee as on a date, including employees whose salary is not set. */
class SalaryStructureDataset extends ReportDataset
{
    public function key(): string
    {
        return 'salary_structure';
    }

    public function label(): string
    {
        return 'Salary Structure';
    }

    public function description(): string
    {
        return 'Fixed monthly salary of each employee as on a date: gross, basic, DA, other, loan, PF/ESIC/TDS and yearly package. Also finds employees without salary.';
    }

    public function icon(): string
    {
        return 'ti ti-cash';
    }

    public function category(): string
    {
        return 'Employees';
    }

    public function period(): ?string
    {
        return 'as_on';
    }

    public function filters(): array
    {
        return ['department', 'employee', 'employee_status', 'salary_state', 'pf', 'esic', 'tds'];
    }

    public function defaultEmployeeStatus(): string
    {
        return 'working';
    }

    public function columns(): array
    {
        return $this->employeeColumns(['employee_code', 'employee_name', 'department', 'designation']) + [
            'salary_set' => self::col('Salary Set', 'yesno', false, 'Salary'),
            'effective_from' => self::col('Effective From', 'date', true, 'Salary'),
            'gross_monthly' => self::col('Gross (monthly)', 'money', true, 'Salary'),
            'basic_monthly' => self::col('Basic (monthly)', 'money', true, 'Salary'),
            'da_monthly' => self::col('DA (monthly)', 'money', true, 'Salary'),
        ] + SalaryHead::ownColumns()->mapWithKeys(function (SalaryHead $head) {
            return [$head->variable() => self::col($head->name . ' (monthly)', 'money', false, 'Salary')];
        })->all() + [
            'other_monthly' => self::col('Other (monthly)', 'money', true, 'Salary'),
        ] + self::otherHeads()->mapWithKeys(function (SalaryHead $head) {
            $label = $head->code === SalaryHead::OTHER ? $head->name . ' (own amount)' : $head->name;

            return [$head->variable() => self::col($label . ' (monthly)', 'money', false, 'Inside Other')];
        })->all() + [
            'loan_monthly' => self::col('Loan / Month', 'money', false, 'Salary'),
            'other_expense_monthly' => self::col('Other Expense / Month', 'money', false, 'Salary'),
            'annual_gross' => self::col('Yearly Gross', 'money', false, 'Salary'),
            'pf_applicable' => self::col('PF', 'yesno', true, 'Statutory'),
            'esic_applicable' => self::col('ESIC', 'yesno', false, 'Statutory'),
            'tds_applicable' => self::col('TDS', 'yesno', false, 'Statutory'),
        ];
    }

    /** Add heads marked "Other" (shown inside Other), each also offered as its own column. */
    private static function otherHeads()
    {
        return SalaryHead::where('is_other', true)->where('add_deduct', SalaryHead::ADD)
            ->orderBy('sequence')->orderBy('name')->get();
    }

    public function rows(array $params): Collection
    {
        $asOn = $params['as_on'];
        $ids = $this->employeeIds($params);

        $day = Carbon::parse($asOn);
        $ownColumns = SalaryHead::ownColumns()->map->variable()->all();
        $otherColumns = self::otherHeads()->map->variable()->all();

        return Employee::with(['department', 'category', 'salaryRates' => function ($query) use ($asOn) {
                $query->with('head')->overlapping($asOn, $asOn);
            }])
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIn('id', $ids ?: [0]);
            })
            ->whereDate('joining_date', '<=', $asOn)
            ->get()
            ->map(function (Employee $employee) use ($day, $ownColumns, $otherColumns) {
                $salary = SalaryStructure::fromRows($employee, $employee->salaryRates, $day, $day);
                $parts = $salary ? $salary->reportParts() : [];

                return $this->employeeValues($employee) + [
                    'salary_set' => (bool) $salary,
                    'effective_from' => $salary ? $salary->effective_from->format('Y-m-d') : null,
                    'gross_monthly' => $salary ? (float) $salary->gross_monthly : null,
                    'basic_monthly' => $salary ? (float) $salary->basic_monthly : null,
                    'da_monthly' => $salary ? (float) $salary->da_monthly : null,
                ] + array_map(function ($variable) use ($salary, $parts) {
                    return $salary ? (float) ($parts[$variable] ?? 0) : null;
                }, array_combine($ownColumns, $ownColumns)) + [
                    'other_monthly' => $salary ? (float) $parts['other'] : null,
                ] + array_map(function ($variable) use ($salary) {
                    return $salary ? (float) ($salary->otherParts()[$variable] ?? 0) : null;
                }, $otherColumns ? array_combine($otherColumns, $otherColumns) : []) + [
                    'loan_monthly' => $salary ? (float) $salary->loan_amount_monthly : null,
                    'other_expense_monthly' => $salary ? (float) $parts['other_expense'] : null,
                    'annual_gross' => $salary ? round((float) $salary->gross_monthly * 12, 2) : null,
                    'pf_applicable' => $salary ? (bool) $salary->pf_applicable : null,
                    'esic_applicable' => $salary ? (bool) $salary->esic_applicable : null,
                    'tds_applicable' => $salary ? (bool) $salary->income_tax_applicable : null,
                ];
            })
            ->filter(function (array $row) use ($params) {
                if ($params['salary_state'] === 'set' && ! $row['salary_set']) {
                    return false;
                }
                if ($params['salary_state'] === 'missing' && $row['salary_set']) {
                    return false;
                }
                foreach (['pf' => 'pf_applicable', 'esic' => 'esic_applicable', 'tds' => 'tds_applicable'] as $filter => $column) {
                    if ($params[$filter] === 'yes' && $row[$column] !== true) {
                        return false;
                    }
                    if ($params[$filter] === 'no' && $row[$column] !== false) {
                        return false;
                    }
                }

                return true;
            })
            ->values();
    }
}
