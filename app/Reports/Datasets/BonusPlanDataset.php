<?php

namespace App\Reports\Datasets;

use App\Models\Employee;
use App\Reports\ReportDataset;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Yearly bonus plan (15% of basic: 3% Raksha Bandhan + 2% Diwali release)
 * next to the bonus and gratuity provisions actually booked in salaries.
 */
class BonusPlanDataset extends ReportDataset
{
    public const KEY = 'bonus_plan';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Bonus & Provisions';
    }

    public function description(): string
    {
        return 'Yearly 15% bonus plan with Raksha Bandhan / Diwali release and balance, plus bonus and gratuity provisions booked in salary.';
    }

    public function icon(): string
    {
        return 'ti ti-gift';
    }

    public function period(): ?string
    {
        return 'year';
    }

    public function defaultEmployeeStatus(): string
    {
        return 'working';
    }

    public function columns(): array
    {
        return ['year' => self::col('Year', 'text', false, 'Bonus')]
            + $this->employeeColumns()
            + [
                'basic_monthly' => self::col('Basic / Month', 'money', true, 'Bonus'),
                'annual_basic' => self::col('Annual Basic', 'money', false, 'Bonus'),
                'yearly_plan' => self::col('Yearly 15%', 'money', true, 'Bonus'),
                'raksha_bandhan' => self::col('Raksha Bandhan 3%', 'money', true, 'Bonus'),
                'diwali' => self::col('Diwali 2%', 'money', true, 'Bonus'),
                'released' => self::col('Released', 'money', false, 'Bonus'),
                'balance' => self::col('Balance', 'money', true, 'Bonus'),
                'bonus_booked' => self::col('Bonus Provision Booked', 'money', false, 'Booked in salary'),
                'gratuity_booked' => self::col('Gratuity Provision Booked', 'money', false, 'Booked in salary'),
            ];
    }

    public function rows(array $params): Collection
    {
        $year = (int) $params['year'];
        $bonus = config('payroll.payroll_rules.bonus');
        $yearEnd = Carbon::create($year, 12, 31)->toDateString();
        $ids = $this->employeeIds($params);

        // Latest Basic by the year end.
        $employees = Employee::with(['department', 'category', 'salaryRates' => function ($query) use ($yearEnd) {
                $query->whereHas('head', function ($head) {
                    $head->where('code', \App\Models\SalaryHead::BASIC);
                })->whereDate('effective_from', '<=', $yearEnd)->orderByDesc('effective_from');
            }])
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIn('id', $ids ?: [0]);
            })
            ->whereDate('joining_date', '<=', $yearEnd)
            ->get();

        $booked = DB::table('payroll_items as i')
            ->join('payroll_employees as pe', 'pe.id', '=', 'i.payroll_employee_id')
            ->join('payroll_runs as r', 'r.id', '=', 'pe.payroll_run_id')
            ->join('payroll_periods as p', 'p.id', '=', 'r.payroll_period_id')
            ->whereIn('pe.employee_id', $employees->pluck('id')->all() ?: [0])
            ->whereNull('i.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereNull('r.deleted_at')
            ->whereBetween('p.period_key', [$year . '-01', $year . '-12'])
            ->whereIn('i.component_name', ['Bonus Provision', 'Gratuity Provision'])
            ->selectRaw('pe.employee_id, i.component_name, SUM(i.amount) as total')
            ->groupBy('pe.employee_id', 'i.component_name')
            ->get()
            ->keyBy(function ($row) {
                return $row->employee_id . '|' . $row->component_name;
            });

        return $employees->map(function (Employee $employee) use ($bonus, $booked, $year) {
            $basic = (float) optional($employee->salaryRates->first())->amount;
            $annual = $basic * 12;
            $plan = round($annual * (float) $bonus['annual_basic_rate'], 2);
            $raksha = round($annual * (float) $bonus['raksha_bandhan_release_rate'], 2);
            $diwali = round($annual * (float) $bonus['diwali_release_rate'], 2);

            return ['year' => (string) $year] + $this->employeeValues($employee) + [
                'basic_monthly' => $basic,
                'annual_basic' => $annual,
                'yearly_plan' => $plan,
                'raksha_bandhan' => $raksha,
                'diwali' => $diwali,
                'released' => $raksha + $diwali,
                'balance' => max(0, round($plan - $raksha - $diwali, 2)),
                'bonus_booked' => (float) optional($booked->get($employee->id . '|Bonus Provision'))->total,
                'gratuity_booked' => (float) optional($booked->get($employee->id . '|Gratuity Provision'))->total,
            ];
        });
    }
}
