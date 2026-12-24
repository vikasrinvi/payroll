<?php

namespace App\Reports\Datasets;

use Illuminate\Support\Collection;

/** ESIC contribution per employee per month: days paid, wages, employee and employer share. */
class EsicStatementDataset extends SalaryRegisterDataset
{
    public function key(): string
    {
        return 'esic_statement';
    }

    public function label(): string
    {
        return 'ESIC Statement';
    }

    public function description(): string
    {
        return 'ESIC wages, days paid, employee 0.75% and employer 3.25% share per employee per month.';
    }

    public function icon(): string
    {
        return 'ti ti-heart-plus';
    }

    public function category(): string
    {
        return 'Statutory';
    }

    public function filters(): array
    {
        return ['department', 'employee', 'employee_status', 'salary_status'];
    }

    public function columns(): array
    {
        return [
            'month' => self::col('Month', 'month', true, 'Salary'),
            'employee_code' => self::col('Emp. Code', 'text', true),
            'employee_name' => self::col('Employee Name', 'text', true),
            'esic_ip_number' => self::col('ESIC IP No.', 'text', true),
            'department' => self::col('Department'),
            'designation' => self::col('Designation'),
            'days_paid' => self::col('Days Paid', 'days', true, 'Days'),
            'esic_wages' => self::col('ESIC Wages', 'money', true, 'Wages'),
            'employee_share' => self::col('Employee Share', 'money', true, 'Contribution'),
            'employer_share' => self::col('Employer Share', 'money', true, 'Contribution'),
            'total' => self::col('Total Contribution', 'money', true, 'Contribution'),
            'salary_status' => self::col('Status', 'text', false, 'Status'),
        ];
    }

    public function rows(array $params): Collection
    {
        $rows = collect();

        $query = $this->baseQuery($params)->where('pe.esic_applicable_snapshot', true);
        $this->eachChunk($query, function ($chunk, $items) use ($rows) {
            foreach ($chunk as $row) {
                $rowItems = $items->get($row->id, collect());
                $employeeItem = $rowItems->firstWhere('component_name', 'Employee ESIC');
                $employee = (float) optional($employeeItem)->amount;
                $employer = (float) optional($rowItems->firstWhere('component_name', 'Employer ESIC'))->amount;
                if ($employee <= 0 && $employer <= 0) {
                    continue; // above the ESIC wage ceiling this month
                }

                $base = $this->makeRow($row, $rowItems);
                $rows->push([
                    'month' => $base['month'],
                    'employee_code' => $base['employee_code'],
                    'employee_name' => $base['employee_name'],
            'esic_ip_number' => $base['esic_ip_number'],
                    'department' => $base['department'],
                    'designation' => $base['designation'],
                    'days_paid' => $base['payable_days'],
                    'esic_wages' => $this->wageWorkedOn($employeeItem, $base['earned_gross']),
                    'employee_share' => round($employee, 2),
                    'employer_share' => round($employer, 2),
                    'total' => round($employee + $employer, 2),
                    'salary_status' => $base['salary_status'],
                ]);
            }
        });

        return $rows;
    }

    /** The wage the shares were worked on (the rule's wage basis, e.g. earned Basic + DA), by days if a rule changed in the month. */
    private function wageWorkedOn($employeeItem, float $fallback): float
    {
        $segments = (json_decode(optional($employeeItem)->meta ?: '{}', true) ?: [])['segments'] ?? [];
        $days = array_sum(array_column($segments, 'days'));
        if (! $days) {
            return $fallback;
        }

        return round(array_sum(array_map(function ($segment) {
            return (float) ($segment['capped_wage'] ?? 0) * (float) ($segment['days'] ?? 0);
        }, $segments)) / $days, 2);
    }
}
