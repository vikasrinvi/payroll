<?php

namespace App\Reports\Datasets;

use Illuminate\Support\Collection;

/**
 * PF of each employee in two months side by side (the first and last month picked): whose PF stopped,
 * started or continues, with the PF wage and net pay of both months.
 */
class PfChangeDataset extends SalaryRegisterDataset
{
    public const STOPPED = 'PF stopped';
    public const STARTED = 'PF started';
    public const CONTINUES = 'PF continues';
    public const NO_PF = 'No PF';
    public const NO_SALARY = 'No salary in the later month';

    public function key(): string
    {
        return 'pf_change';
    }

    public function label(): string
    {
        return 'PF Change Between Two Months';
    }

    public function description(): string
    {
        return 'PF of each employee in the first and the last month picked: whose PF stopped, started or continues.';
    }

    public function icon(): string
    {
        return 'ti ti-arrows-diff';
    }

    public function category(): string
    {
        return 'Statutory';
    }

    public function periodLabel(): string
    {
        return 'Compare months (first → last)';
    }

    public function filters(): array
    {
        return ['department', 'employee', 'employee_status', 'salary_status'];
    }

    public function defaultSort(): array
    {
        return ['serial_no', 'asc'];
    }

    public function columns(): array
    {
        return $this->employeeColumns(['employee_code', 'employee_name', 'department', 'uan_number']) + [
            'pf_change' => self::col('PF Change', 'text', true, 'PF'),
            'month_before' => self::col('First Month', 'month', true, 'PF'),
            'pf_before' => self::col('PF (first month)', 'money', true, 'PF'),
            'pf_wage_before' => self::col('PF Wage (first month)', 'money', false, 'PF'),
            'net_before' => self::col('Net Pay (first month)', 'money', false, 'PF'),
            'month_now' => self::col('Last Month', 'month', true, 'PF'),
            'pf_now' => self::col('PF (last month)', 'money', true, 'PF'),
            'pf_wage_now' => self::col('PF Wage (last month)', 'money', false, 'PF'),
            'net_now' => self::col('Net Pay (last month)', 'money', false, 'PF'),
        ];
    }

    public function rows(array $params): Collection
    {
        $monthRows = function (string $month) use ($params) {
            return parent::rows(['month_from' => $month, 'month_to' => $month] + $params)->keyBy('employee_code');
        };
        $before = $monthRows($params['month_from']);
        $now = $monthRows($params['month_to']);
        $identity = array_flip(self::EMPLOYEE_COLUMNS);

        return $before->keys()->merge($now->keys())->unique()->map(function ($code) use ($before, $now, $identity, $params) {
            $first = $before->get($code);
            $last = $now->get($code);
            $pfBefore = (float) ($first['c_employee_pf'] ?? 0);
            $pfNow = (float) ($last['c_employee_pf'] ?? 0);
            if ($pfBefore > 0 && ! $last) {
                $change = self::NO_SALARY;
            } elseif ($pfBefore > 0 && $pfNow <= 0) {
                $change = self::STOPPED;
            } elseif ($pfBefore <= 0 && $pfNow > 0) {
                $change = self::STARTED;
            } else {
                $change = $pfNow > 0 ? self::CONTINUES : self::NO_PF;
            }

            return array_intersect_key($last ?: $first, $identity) + [
                'pf_change' => $change,
                'month_before' => $params['month_from'],
                'pf_before' => $first ? $pfBefore : null,
                'pf_wage_before' => $first ? $first['pf_wage'] : null,
                'net_before' => $first ? $first['net_pay'] : null,
                'month_now' => $params['month_to'],
                'pf_now' => $last ? $pfNow : null,
                'pf_wage_now' => $last ? $last['pf_wage'] : null,
                'net_now' => $last ? $last['net_pay'] : null,
            ];
        })->values();
    }
}
