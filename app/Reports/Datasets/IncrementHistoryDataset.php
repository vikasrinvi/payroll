<?php

namespace App\Reports\Datasets;

use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Reports\ReportDataset;
use App\Support\SalaryStructure;
use Illuminate\Support\Collection;

/** Every salary change with the previous amounts and the increase (amount and %). */
class IncrementHistoryDataset extends ReportDataset
{
    public function key(): string
    {
        return 'increment_history';
    }

    public function label(): string
    {
        return 'Increment History';
    }

    public function description(): string
    {
        return 'Salary changes in a date range with previous and new gross/basic, increase amount and increase %.';
    }

    public function icon(): string
    {
        return 'ti ti-trending-up';
    }

    public function category(): string
    {
        return 'Employees';
    }

    public function period(): ?string
    {
        return 'date_range';
    }

    public function periodLabel(): string
    {
        return 'Effective from';
    }

    public function defaultSort(): array
    {
        return ['effective_from', 'asc'];
    }

    public function columns(): array
    {
        return $this->employeeColumns() + [
            'effective_from' => self::col('Effective From', 'date', true, 'Increment'),
            'effective_to' => self::col('Effective To', 'date', false, 'Increment'),
            'previous_gross' => self::col('Previous Gross', 'money', true, 'Increment'),
            'new_gross' => self::col('New Gross', 'money', true, 'Increment'),
            'gross_increase' => self::col('Gross Increase', 'money', true, 'Increment'),
            'gross_increase_percent' => self::col('Increase %', 'percent', true, 'Increment'),
            'previous_basic' => self::col('Previous Basic', 'money', false, 'Increment'),
            'new_basic' => self::col('New Basic', 'money', false, 'Increment'),
            'basic_increase' => self::col('Basic Increase', 'money', false, 'Increment'),
            'change_type' => self::col('Type', 'text', true, 'Increment'),
        ];
    }

    public function rows(array $params): Collection
    {
        $ids = $this->employeeIds($params);
        // Employees with a rate change (new rate or a head stopped) in the dates, with all their rates.
        $employeeIds = EmployeeSalaryRate::where(function ($query) use ($params) {
                $query->whereBetween('effective_from', [$params['date_from'], $params['date_to']])
                    ->orWhereBetween('effective_to', [date('Y-m-d', strtotime($params['date_from'] . ' -1 day')), date('Y-m-d', strtotime($params['date_to'] . ' -1 day'))]);
            })
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIn('employee_id', $ids ?: [0]);
            })
            ->distinct()
            ->pluck('employee_id');

        return Employee::with(['department', 'category', 'salaryRates.head'])->whereIn('id', $employeeIds->all() ?: [0])->get()
            ->flatMap(function (Employee $employee) use ($params) {
                $timeline = SalaryStructure::timeline($employee, $employee->salaryRates)->values();

                return $timeline->map(function (SalaryStructure $change, int $index) use ($employee, $timeline, $params) {
                    $on = $change->effective_from->format('Y-m-d');
                    if ($on < $params['date_from'] || $on > $params['date_to']) {
                        return null;
                    }
                    $previous = $index > 0 ? $timeline[$index - 1] : null;
                    $next = $timeline[$index + 1] ?? null;
                    $previousGross = $previous ? $previous->gross_monthly : null;
                    $newGross = $change->gross_monthly;
                    $increase = $previous ? round($newGross - $previousGross, 2) : null;

                    return $this->employeeValues($employee) + [
                        'effective_from' => $on,
                        'effective_to' => $next ? $next->effective_from->copy()->subDay()->format('Y-m-d') : null,
                        'previous_gross' => $previousGross,
                        'new_gross' => $newGross,
                        'gross_increase' => $increase,
                        'gross_increase_percent' => $previous && $previousGross > 0 ? round($increase / $previousGross * 100, 2) : null,
                        'previous_basic' => $previous ? $previous->basic_monthly : null,
                        'new_basic' => $change->basic_monthly,
                        'basic_increase' => $previous ? round($change->basic_monthly - $previous->basic_monthly, 2) : null,
                        'change_type' => ! $previous ? 'First salary' : ($increase > 0 ? 'Increment' : ($increase < 0 ? 'Decrease' : 'Revision')),
                    ];
                })->filter();
            })->values();
    }
}
