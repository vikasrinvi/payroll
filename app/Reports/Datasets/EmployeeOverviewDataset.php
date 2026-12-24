<?php

namespace App\Reports\Datasets;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\StatutoryPayrollRule;
use App\Models\SalaryHead;
use App\Reports\ReportDataset;
use App\Repositories\AttendanceRepository;
use App\Support\PayrollConstants;
use App\Support\SalaryStructure;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One line per employee answering the usual management questions "up to a month":
 * salary now, this month's salary, money credited since joining / this FY,
 * PF that should be deducted on Basic + DA vs what was deducted, leave used and
 * balance, absences this month, and increments.
 * Every figure comes from a grouped query, so it stays fast for large teams.
 */
class EmployeeOverviewDataset extends ReportDataset
{
    private AttendanceRepository $attendance;

    public function __construct(AttendanceRepository $attendance)
    {
        $this->attendance = $attendance;
    }

    public function key(): string
    {
        return 'employee_overview';
    }

    public function label(): string
    {
        return 'Employee All Details';
    }

    public function description(): string
    {
        return 'Everything about each employee up to a month in one line: salary, this month\'s pay, money credited since joining, PF due on Basic + DA vs deducted, leave balance, absences and increments.';
    }

    public function icon(): string
    {
        return 'ti ti-id';
    }

    public function category(): string
    {
        return 'Employees';
    }

    public function period(): ?string
    {
        return 'upto_month';
    }

    public function periodLabel(): string
    {
        return 'Up to month';
    }

    public function defaultEmployeeStatus(): string
    {
        return 'working';
    }

    public function columns(): array
    {
        return $this->employeeColumns(['employee_code', 'employee_name', 'department', 'joining_date']) + [
            'service_years' => self::col('Service (years)', 'number', false),

            'gross_monthly' => self::col('Gross / Month', 'money', true, 'Current salary'),
            'basic_monthly' => self::col('Basic / Month', 'money', true, 'Current salary'),
            'da_monthly' => self::col('DA / Month', 'money', true, 'Current salary'),
            'other_monthly' => self::col('Other / Month', 'money', false, 'Current salary'),
        ] + $this->salaryHeads()->mapWithKeys(function (SalaryHead $head) {
            // Each head of Salary Master (HRA, Special Allowance, CCA…); Other's own amount apart from the heads inside it.
            $label = $head->code === SalaryHead::OTHER ? $head->name . ' (own amount)' : $head->name;

            return [self::headKey($head->code) => self::col($label . ' / Month', 'money', false, 'Current salary')];
        })->all() + [
            'salary_from' => self::col('Salary Since', 'date', false, 'Current salary'),

            'month_status' => self::col('This Month Salary Status', 'text', true, 'This month'),
            'month_gross' => self::col('This Month Earned Gross', 'money', false, 'This month'),
            'month_net' => self::col('This Month Net Pay', 'money', true, 'This month'),
            'month_present' => self::col('Present Days', 'days', false, 'This month'),
            'month_absent' => self::col('Absent Days', 'days', true, 'This month'),
            'month_leave' => self::col('Leave Days', 'days', true, 'This month'),
            'month_lop' => self::col('LOP Days', 'days', false, 'This month'),

            'credited_total' => self::col('Credited Since Joining', 'money', true, 'Money credited'),
            'credited_fy' => self::col('Credited This FY', 'money', false, 'Money credited'),
            'months_paid' => self::col('Months Paid', 'number', false, 'Money credited'),
            'gross_earned_total' => self::col('Gross Earned Since Joining', 'money', false, 'Money credited'),

            'pf_wage' => self::col('PF Wage (Basic + DA)', 'money', false, 'PF'),
            'pf_due_employee' => self::col('PF Due (Employee)', 'money', true, 'PF'),
            'pf_due_employer' => self::col('PF Due (Employer)', 'money', false, 'PF'),
            'pf_deducted_month' => self::col('PF Deducted This Month', 'money', true, 'PF'),
            'pf_difference' => self::col('PF Difference', 'money', false, 'PF'),
            'pf_employee_total' => self::col('Employee PF Since Joining', 'money', false, 'PF'),
            'pf_employer_total' => self::col('Employer PF Since Joining', 'money', false, 'PF'),

            'el_entitled' => self::col('EL Entitled (Year)', 'days', false, 'Leave'),
            'el_used' => self::col('EL Used', 'days', false, 'Leave'),
            'el_balance' => self::col('EL Balance', 'days', true, 'Leave'),
            'paid_leave_balance' => self::col('All Paid Leave Balance', 'days', false, 'Leave'),
            'leave_taken_year' => self::col('Leave Taken This Year', 'days', true, 'Leave'),
            'absent_year' => self::col('Absent This Year', 'days', false, 'Leave'),

            'last_increment_on' => self::col('Last Increment On', 'date', false, 'Increment'),
            'last_increment' => self::col('Last Increment', 'money', true, 'Increment'),
            'last_increment_percent' => self::col('Last Increment %', 'percent', false, 'Increment'),
            'increment_last_fy' => self::col('Increment Last FY', 'money', true, 'Increment'),
            'increment_this_fy' => self::col('Increment This FY', 'money', false, 'Increment'),
        ];
    }

    private ?Collection $salaryHeads = null;

    /** Add heads of Salary Master other than Basic and DA, in master order. */
    private function salaryHeads(): Collection
    {
        if ($this->salaryHeads === null) {
            $this->salaryHeads = SalaryHead::where('add_deduct', SalaryHead::ADD)
                ->whereNotIn('code', [SalaryHead::BASIC, SalaryHead::DA])
                ->orderBy('sequence')->orderBy('name')->get();
        }

        return $this->salaryHeads;
    }

    /** hra -> head_month_hra */
    private static function headKey(string $code): string
    {
        return 'head_month_' . $code;
    }

    public function rows(array $params): Collection
    {
        $monthKey = $params['month_to'];
        $monthStart = $this->monthStart($monthKey);
        $monthEnd = $monthStart->copy()->endOfMonth();
        $countUntil = $monthEnd->copy()->min(Carbon::today());
        $fyStart = Carbon::create($monthStart->month >= 4 ? $monthStart->year : $monthStart->year - 1, 4, 1);
        $lastFyStart = $fyStart->copy()->subYear();
        $yearStart = $monthStart->copy()->startOfYear();

        $ids = $this->employeeIds($params);
        $employees = Employee::with(['department', 'category', 'salaryRates.head'])
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIntegerInRaw('id', $ids ?: [0]);
            })
            ->whereDate('joining_date', '<=', $monthEnd->toDateString())
            ->get();
        $employeeIds = $employees->pluck('id')->all() ?: [0];

        // Latest revision of every salary month up to the chosen month.
        $runIds = DB::table('payroll_runs as r')
            ->join('payroll_periods as p', 'p.id', '=', 'r.payroll_period_id')
            ->whereNull('r.deleted_at')
            ->whereNull('p.deleted_at')
            ->where('p.period_key', '<=', $monthKey)
            ->orderBy('r.revision')
            ->get(['r.id', 'r.payroll_period_id', 'p.period_key'])
            ->keyBy('payroll_period_id');
        $runIdList = $runIds->pluck('id')->all() ?: [0];
        $runOfMonth = optional($runIds->firstWhere('period_key', $monthKey))->id;

        $paid = PayrollConstants::PAYROLL_PAID;
        $totals = DB::table('payroll_employees as pe')
            ->join('payroll_runs as r', 'r.id', '=', 'pe.payroll_run_id')
            ->join('payroll_periods as p', 'p.id', '=', 'r.payroll_period_id')
            ->whereIntegerInRaw('pe.payroll_run_id', $runIdList)
            ->whereIntegerInRaw('pe.employee_id', $employeeIds)
            ->whereNull('pe.deleted_at')
            ->groupBy('pe.employee_id')
            ->selectRaw('pe.employee_id,
                SUM(CASE WHEN pe.status = ? THEN pe.net_pay ELSE 0 END) as credited_total,
                SUM(CASE WHEN pe.status = ? AND p.period_key >= ? THEN pe.net_pay ELSE 0 END) as credited_fy,
                SUM(CASE WHEN pe.status = ? THEN 1 ELSE 0 END) as months_paid,
                SUM(CASE WHEN pe.status = ? THEN pe.gross_pay ELSE 0 END) as gross_earned_total',
                [$paid, $paid, $fyStart->format('Y-m'), $paid, $paid])
            ->get()
            ->keyBy('employee_id');

        $pfTotals = DB::table('payroll_items as i')
            ->join('payroll_employees as pe', 'pe.id', '=', 'i.payroll_employee_id')
            ->whereIntegerInRaw('pe.payroll_run_id', $runIdList)
            ->whereIntegerInRaw('pe.employee_id', $employeeIds)
            ->where('pe.status', $paid)
            ->whereNull('pe.deleted_at')
            ->whereNull('i.deleted_at')
            ->whereIn('i.component_name', ['Employee PF', 'Employer PF', 'Employer Pension'])
            ->groupBy('pe.employee_id')
            ->selectRaw("pe.employee_id,
                SUM(CASE WHEN i.component_name = 'Employee PF' THEN i.amount ELSE 0 END) as employee_pf,
                SUM(CASE WHEN i.component_name <> 'Employee PF' THEN i.amount ELSE 0 END) as employer_pf")
            ->get()
            ->keyBy('employee_id');

        // Absent / before-joining days are cut by their own line: earned gross = gross − that cut (as Earned Gross
        // in the salary register).
        $unpaid = DB::table('payroll_items as i')
            ->join('payroll_employees as pe', 'pe.id', '=', 'i.payroll_employee_id')
            ->whereIntegerInRaw('pe.payroll_run_id', $runIdList)
            ->whereIntegerInRaw('pe.employee_id', $employeeIds)
            ->whereNull('pe.deleted_at')
            ->whereNull('i.deleted_at')
            ->whereIn('i.component_name', [\App\Models\PayrollEmployee::ATTENDANCE_DEDUCTION, \App\Models\PayrollEmployee::BEFORE_JOINING])
            ->groupBy('pe.employee_id')
            ->selectRaw('pe.employee_id,
                SUM(CASE WHEN pe.status = ? THEN i.amount ELSE 0 END) as paid_total,
                SUM(CASE WHEN pe.payroll_run_id = ? THEN i.amount ELSE 0 END) as this_month', [$paid, (int) $runOfMonth])
            ->get()
            ->keyBy('employee_id');

        $thisMonth = $runOfMonth
            ? DB::table('payroll_employees as pe')
                ->leftJoin('payroll_items as i', function ($join) {
                    $join->on('i.payroll_employee_id', '=', 'pe.id')->where('i.component_name', '=', 'Employee PF')->whereNull('i.deleted_at');
                })
                ->where('pe.payroll_run_id', $runOfMonth)
                ->whereNull('pe.deleted_at')
                ->whereIntegerInRaw('pe.employee_id', $employeeIds)
                ->get(['pe.employee_id', 'pe.status', 'pe.gross_pay', 'pe.net_pay', 'pe.lop_days', 'i.amount as employee_pf'])
                ->keyBy('employee_id')
            : collect();

        $attendanceMonth = $this->attendanceCounts($employeeIds, $monthStart, $countUntil);
        $absentYear = DB::table('attendance_entries')
            ->whereNull('deleted_at')
            ->whereIntegerInRaw('employee_id', $employeeIds)
            ->where('status', PayrollConstants::ATTENDANCE_ABSENT)
            ->whereBetween('attendance_date', [$yearStart->toDateString(), $countUntil->toDateString()])
            ->groupBy('employee_id')
            ->selectRaw("employee_id, SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) as days")
            ->pluck('days', 'employee_id');
        $leaveUsed = DB::table('attendance_entries')
            ->whereNull('deleted_at')
            ->whereIntegerInRaw('employee_id', $employeeIds)
            ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
            ->whereBetween('attendance_date', [$yearStart->toDateString(), $monthEnd->toDateString()])
            ->groupBy('employee_id', 'leave_type_id')
            ->selectRaw("employee_id, leave_type_id, SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) as days")
            ->get()
            ->groupBy('employee_id');

        $paidTypes = LeaveType::where('status', PayrollConstants::STATUS_ACTIVE)->where('is_paid', true)->get();
        $earnedCodes = array_map('strtoupper', config('payroll.payroll_rules.leave_policy.earned_leave_codes', ['EL']));
        $earnedType = $paidTypes->first(function (LeaveType $type) use ($earnedCodes) {
            return in_array(strtoupper((string) $type->code), $earnedCodes, true);
        });
        $pfRule = $this->pfRule($monthStart, $monthEnd);
        $today = Carbon::today();

        return $employees->map(function (Employee $employee) use (
            $totals, $pfTotals, $unpaid, $thisMonth, $attendanceMonth, $absentYear, $leaveUsed, $paidTypes, $earnedType,
            $pfRule, $monthStart, $monthEnd, $fyStart, $lastFyStart, $today
        ) {
            $current = SalaryStructure::fromRows($employee, $employee->salaryRates, $monthEnd->copy()->startOfMonth(), $monthEnd);

            $basic = $current ? (float) $current->basic_monthly : 0.0;
            $da = $current ? (float) $current->da_monthly : 0.0;
            $pfApplies = $current && $current->pf_applicable;
            $pfWage = $pfApplies ? ($pfRule['ceiling'] > 0 ? min($basic + $da, $pfRule['ceiling']) : $basic + $da) : 0.0;
            $pfDueEmployee = $pfApplies ? round($pfWage * $pfRule['employee_rate']) : 0.0;
            $month = $thisMonth->get($employee->id);
            $pfDeducted = $month ? round((float) $month->employee_pf) : null;

            $used = collect($leaveUsed->get($employee->id, []))->pluck('days', 'leave_type_id');
            $year = (int) $monthStart->year;
            $paidBalance = 0.0;
            foreach ($paidTypes as $type) {
                $paidBalance += max(0, $this->attendance->paidLeaveEntitlement($employee, $type, $year) - (float) $used->get($type->id, 0));
            }
            $elEntitled = $earnedType ? $this->attendance->paidLeaveEntitlement($employee, $earnedType, $year) : null;
            $elUsed = $earnedType ? (float) $used->get($earnedType->id, 0) : null;

            $increments = $this->increments(SalaryStructure::timeline($employee, $employee->salaryRates));
            $lastIncrement = $increments->filter(function ($change) use ($monthEnd) {
                return $change['on']->lte($monthEnd) && $change['amount'] > 0;
            })->last();
            $incrementIn = function (Carbon $from, Carbon $to) use ($increments) {
                return round($increments->filter(function ($change) use ($from, $to) {
                    return $change['amount'] > 0 && $change['on']->gte($from) && $change['on']->lt($to);
                })->sum('amount'), 2);
            };
            $counts = $attendanceMonth->get($employee->id, []);
            $total = $totals->get($employee->id);
            $pf = $pfTotals->get($employee->id);
            $cut = $unpaid->get($employee->id);

            return $this->employeeValues($employee) + [
                'service_years' => $employee->joining_date->lte($today) ? round($employee->joining_date->floatDiffInYears($today), 1) : 0,
                'gross_monthly' => $current ? (float) $current->gross_monthly : null,
                'basic_monthly' => $current ? $basic : null,
                'da_monthly' => $current ? $da : null,
                'other_monthly' => $current ? (float) $current->reportParts()['other'] : null,
            ] + $this->salaryHeads()->mapWithKeys(function (SalaryHead $head) use ($current) {
                return [self::headKey($head->code) => $current ? $current->amount($head->code) : null];
            })->all() + [
                'salary_from' => $current ? $current->effective_from->format('Y-m-d') : null,

                'month_status' => ! $month ? 'Not generated' : ((int) $month->status === PayrollConstants::PAYROLL_PAID ? 'Transferred' : 'Draft'),
                'month_gross' => $month ? round(max(0, (float) $month->gross_pay - (float) optional($cut)->this_month), 2) : null,
                'month_net' => $month ? (float) $month->net_pay : null,
                'month_present' => $counts['present'] ?? 0,
                'month_absent' => $counts['absent'] ?? 0,
                'month_leave' => $counts['leave'] ?? 0,
                'month_lop' => $month && $month->lop_days !== null ? (float) $month->lop_days : null,

                'credited_total' => $total ? (float) $total->credited_total : 0.0,
                'credited_fy' => $total ? (float) $total->credited_fy : 0.0,
                'months_paid' => $total ? (int) $total->months_paid : 0,
                'gross_earned_total' => $total ? round((float) $total->gross_earned_total - (float) optional($cut)->paid_total, 2) : 0.0,

                'pf_wage' => $pfApplies ? $pfWage : null,
                'pf_due_employee' => $pfApplies ? $pfDueEmployee : null,
                'pf_due_employer' => $pfApplies ? round($pfWage * $pfRule['employer_rate']) : null,
                'pf_deducted_month' => $pfDeducted,
                'pf_difference' => $pfApplies && $pfDeducted !== null ? $pfDeducted - $pfDueEmployee : null,
                'pf_employee_total' => $pf ? (float) $pf->employee_pf : 0.0,
                'pf_employer_total' => $pf ? (float) $pf->employer_pf : 0.0,

                'el_entitled' => $elEntitled,
                'el_used' => $elUsed,
                'el_balance' => $earnedType ? max(0, round($elEntitled - $elUsed, 2)) : null,
                'paid_leave_balance' => round($paidBalance, 2),
                'leave_taken_year' => round((float) $used->sum(), 2),
                'absent_year' => (float) $absentYear->get($employee->id, 0),

                'last_increment_on' => $lastIncrement ? $lastIncrement['on']->format('Y-m-d') : null,
                'last_increment' => $lastIncrement ? $lastIncrement['amount'] : null,
                'last_increment_percent' => $lastIncrement ? $lastIncrement['percent'] : null,
                'increment_last_fy' => $incrementIn($lastFyStart, $fyStart),
                'increment_this_fy' => $incrementIn($fyStart, $monthEnd->copy()->addDay()),
            ];
        })->values();
    }

    /** employee_id => [present, absent, leave] for the month (half-day leave = 0.5 leave + 0.5 present). */
    private function attendanceCounts(array $employeeIds, Carbon $from, Carbon $until): Collection
    {
        if ($until->lt($from)) {
            return collect();
        }

        return DB::table('attendance_entries')
            ->whereNull('deleted_at')
            ->whereIntegerInRaw('employee_id', $employeeIds)
            ->whereBetween('attendance_date', [$from->toDateString(), $until->toDateString()])
            ->whereIn('status', [PayrollConstants::ATTENDANCE_PRESENT, PayrollConstants::ATTENDANCE_ABSENT, PayrollConstants::ATTENDANCE_LEAVE])
            ->groupBy('employee_id', 'status')
            ->selectRaw("employee_id, status,
                SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) as days,
                SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 0 END) as half_present")
            ->get()
            ->groupBy('employee_id')
            ->map(function ($rows) {
                $byStatus = $rows->keyBy('status');
                $leaveRow = $byStatus->get(PayrollConstants::ATTENDANCE_LEAVE);
                $absentRow = $byStatus->get(PayrollConstants::ATTENDANCE_ABSENT);

                return [
                    'present' => (float) optional($byStatus->get(PayrollConstants::ATTENDANCE_PRESENT))->days + (float) optional($leaveRow)->half_present + (float) optional($absentRow)->half_present,
                    'absent' => (float) optional($absentRow)->days,
                    'leave' => (float) optional($leaveRow)->days,
                ];
            });
    }

    /** Salary changes with the increase over the previous entry. */
    private function increments(Collection $histories): Collection
    {
        $previous = null;

        return $histories->map(function ($salary) use (&$previous) {
            $change = null;
            if ($previous) {
                $amount = round((float) $salary->gross_monthly - (float) $previous->gross_monthly, 2);
                $change = [
                    'on' => $salary->effective_from->copy(),
                    'amount' => $amount,
                    'percent' => (float) $previous->gross_monthly > 0 ? round($amount / (float) $previous->gross_monthly * 100, 2) : null,
                ];
            }
            $previous = $salary;

            return $change;
        })->filter()->values();
    }

    /** PF rule (wage ceiling and rates) in force in the month: statutory master first, config as fallback. */
    private function pfRule(Carbon $monthStart, Carbon $monthEnd): array
    {
        $rule = StatutoryPayrollRule::where('rule_type', 'pf')
            ->where('status', PayrollConstants::STATUS_ACTIVE)
            ->whereDate('effective_from', '<=', $monthEnd->toDateString())
            ->where(function ($query) use ($monthStart) {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $monthStart->toDateString());
            })
            ->orderByDesc('effective_from')
            ->first();

        if ($rule) {
            return [
                'ceiling' => (float) $rule->wage_ceiling,
                'employee_rate' => (float) $rule->employee_rate,
                'employer_rate' => (float) $rule->employer_rate + (float) $rule->pension_rate,
            ];
        }

        $rules = config('payroll.payroll_rules.pf_rules');
        $current = $rules['current'];
        $use = $current['effective_from'] && $monthStart->format('Y-m') >= $current['effective_from'] ? $current : $rules['old'];

        return [
            'ceiling' => (float) $use['basic_ceiling'],
            'employee_rate' => (float) $use['employee_rate'],
            'employer_rate' => (float) $use['employer_pf_rate'] + (float) $use['employer_pension_rate'],
        ];
    }
}
