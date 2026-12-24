<?php

namespace App\Repositories;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollEmployee;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Reports\ReportEngine;
use App\Support\PayrollConstants;
use App\Support\TableCache;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Dashboard numbers. Salary, attendance, leave and increment figures come from
 * the same report engine as the Reports page, so the two always agree, and
 * every widget can open the matching report.
 */
class DashboardRepository
{
    private PayrollRunRepository $payrollRuns;
    private ReportEngine $engine;

    public function __construct(PayrollRunRepository $payrollRuns, ReportEngine $engine)
    {
        $this->payrollRuns = $payrollRuns;
        $this->engine = $engine;
    }

    public function payrollSummary(?string $salaryMonth = null): array
    {
        $salaryMonth = $salaryMonth ?: Carbon::today()->subMonthNoOverflow()->format('Y-m');
        $monthStart = Carbon::createFromFormat('Y-m', $salaryMonth)->startOfMonth();
        $latestRun = PayrollRun::with('period')
            ->orderByDesc(PayrollPeriod::select('period_key')->whereColumn('payroll_periods.id', 'payroll_runs.payroll_period_id'))
            ->orderByDesc('revision')
            ->first();

        return [
            'workingEmployees' => Employee::whereIn('status', PayrollConstants::workingEmployeeStatuses())->count(),
            'latestRun' => $latestRun,
            'latestNetPay' => $latestRun ? PayrollEmployee::where('payroll_run_id', $latestRun->id)->sum('net_pay') : 0,
            'todayLeaves' => $this->todayLeaves(),
            'salaryMonth' => $salaryMonth,
            'readiness' => $this->payrollRuns->monthReadiness($salaryMonth),
            // Holiday dates of the month the user's employees may have (everyone's and their category's).
            'monthHolidays' => \App\Support\HolidayCalendar::anyCategory($monthStart->copy(), $monthStart->copy()->endOfMonth())->count(),
            'pendingLeaveCount' => LeaveRequest::where('status', PayrollConstants::LEAVE_PENDING)->count(),
            'analytics' => TableCache::remember('reports', ['dashboard', $salaryMonth, Carbon::today()->toDateString()], function () use ($salaryMonth) {
                return $this->analytics($salaryMonth);
            }),
        ];
    }

    /** Everything the charts, tiles and lists need for one salary month. */
    private function analytics(string $month): array
    {
        $monthStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $trendFrom = $monthStart->copy()->subMonthsNoOverflow(11)->format('Y-m');
        $previous = $monthStart->copy()->subMonthNoOverflow()->format('Y-m');

        $trend = $this->salaryTrend($trendFrom, $month);
        $current = $trend[$month];
        $before = $trend[$previous] ?? null;

        $attendance = $this->engine->run($this->engine->normalize([
            'dataset' => 'attendance_summary', 'month_from' => $month, 'month_to' => $month,
            'columns' => ['working_days', 'present', 'absent', 'leave', 'not_marked'],
        ]), false)['totals'];

        $readiness = $this->payrollRuns->monthReadiness($month);
        $working = Employee::with('department')->whereIn('status', PayrollConstants::workingEmployeeStatuses())->get();

        return [
            'month_label' => $monthStart->format('F Y'),
            'kpis' => [
                'employees' => $working->count(),
                'joiners' => $working->filter(function (Employee $employee) use ($monthStart) {
                    return $employee->joining_date && $employee->joining_date->format('Y-m') === $monthStart->format('Y-m');
                })->count(),
                'net_pay' => $current['net_pay'],
                'net_pay_change' => $this->change($current['net_pay'], $before['net_pay'] ?? null),
                'earned_gross' => $current['earned_gross'],
                'deductions' => $current['total_deductions'],
                'ctc' => $current['ctc'],
                'ctc_change' => $this->change($current['ctc'], $before['ctc'] ?? null),
                'pf_total' => $current['employee_pf'] + $current['employer_pf'],
                'esic_total' => $current['employee_esic'] + $current['employer_esic'],
                'tds' => $current['tds'],
                'paid_count' => $current['records'],
                'attendance_percent' => ($attendance['working_days'] ?? 0) > 0
                    ? round((($attendance['present'] ?? 0) + ($attendance['leave'] ?? 0)) / $attendance['working_days'] * 100, 1)
                    : null,
                'transferred' => $readiness['released_count'],
                'draft' => $readiness['pending_release_count'],
                'not_generated' => $readiness['not_generated']->count() + $readiness['missing_salary']->count(),
                'pending_leaves' => LeaveRequest::where('status', PayrollConstants::LEAVE_PENDING)->count(),
            ],
            'trend' => array_values($trend),
            'status' => [
                'Transferred' => $readiness['released_count'],
                'Draft' => $readiness['pending_release_count'],
                'Not generated' => $readiness['not_generated']->count(),
                'Salary not set' => $readiness['missing_salary']->count(),
            ],
            'departments' => $this->departmentCost($month),
            'headcount' => $working->groupBy(function (Employee $employee) {
                return optional($employee->department)->name ?: 'No department';
            })->map->count()->sortDesc()->all(),
            'attendance' => [
                'Present' => (float) ($attendance['present'] ?? 0),
                'Leave' => (float) ($attendance['leave'] ?? 0),
                'Absent' => (float) ($attendance['absent'] ?? 0),
                'Not marked' => (float) ($attendance['not_marked'] ?? 0),
            ],
            'lop' => $this->topLop($month),
            'increments' => $this->recentIncrements(),
            'pending_leaves' => LeaveRequest::with(['employee', 'leaveType'])
                ->where('status', PayrollConstants::LEAVE_PENDING)
                ->orderBy('start_date')
                ->limit(5)
                ->get()
                ->map(function (LeaveRequest $leave) {
                    return [
                        'name' => optional($leave->employee)->name,
                        'type' => optional($leave->leaveType)->name,
                        'dates' => $leave->start_date->format('d M') . ($leave->end_date->ne($leave->start_date) ? ' – ' . $leave->end_date->format('d M') : ''),
                        'days' => (float) $leave->days,
                    ];
                })->all(),
        ];
    }

    /** Month => totals for the last 12 salary months (zeros where no salary was made). */
    private function salaryTrend(string $from, string $to): array
    {
        $result = $this->engine->run($this->engine->normalize([
            'dataset' => 'salary_register', 'month_from' => $from, 'month_to' => $to,
            'group_by' => 'month', 'mode' => 'summary',
            'columns' => ['month', 'earned_gross', 'total_deductions', 'net_pay', 'employer_cost', 'ctc',
                'c_employee_pf', 'c_employer_pf', 'c_employee_esic', 'c_employer_esic', 'c_income_tax_tds'],
        ]), false);
        $byMonth = $result['lines']->keyBy(function ($line) {
            return $line['values']['month'];
        });

        $trend = [];
        for ($month = Carbon::createFromFormat('Y-m', $from)->startOfMonth(); $month->format('Y-m') <= $to; $month->addMonth()) {
            $values = optional($byMonth->get($month->format('Y-m')))['values'] ?? [];
            $trend[$month->format('Y-m')] = [
                'month' => $month->format('Y-m'),
                'label' => $month->format('M y'),
                'records' => (int) ($values['row_count'] ?? 0),
                'earned_gross' => (float) ($values['earned_gross'] ?? 0),
                'total_deductions' => (float) ($values['total_deductions'] ?? 0),
                'net_pay' => (float) ($values['net_pay'] ?? 0),
                'employer_cost' => (float) ($values['employer_cost'] ?? 0),
                'ctc' => (float) ($values['ctc'] ?? 0),
                'employee_pf' => (float) ($values['c_employee_pf'] ?? 0),
                'employer_pf' => (float) ($values['c_employer_pf'] ?? 0),
                'employee_esic' => (float) ($values['c_employee_esic'] ?? 0),
                'employer_esic' => (float) ($values['c_employer_esic'] ?? 0),
                'tds' => (float) ($values['c_income_tax_tds'] ?? 0),
            ];
        }

        return $trend;
    }

    private function departmentCost(string $month): array
    {
        return $this->engine->run($this->engine->normalize([
            'dataset' => 'salary_register', 'month_from' => $month, 'month_to' => $month,
            'group_by' => 'department', 'mode' => 'summary', 'sort_by' => 'ctc', 'sort_dir' => 'desc',
            'columns' => ['department', 'net_pay', 'total_deductions', 'ctc'],
        ]), false)['lines']->map(function ($line) {
            return [
                'department' => $line['values']['department'] ?: 'No department',
                'people' => (int) $line['values']['row_count'],
                'net_pay' => (float) ($line['values']['net_pay'] ?? 0),
                'deductions' => (float) ($line['values']['total_deductions'] ?? 0),
                'ctc' => (float) ($line['values']['ctc'] ?? 0),
            ];
        })->values()->all();
    }

    private function topLop(string $month): array
    {
        return $this->engine->run($this->engine->normalize([
            'dataset' => 'salary_register', 'month_from' => $month, 'month_to' => $month,
            'conditions' => [['column' => 'lop_days', 'op' => 'gt', 'value' => '0']],
            'sort_by' => 'lop_days', 'sort_dir' => 'desc',
            'columns' => ['employee_name', 'department', 'lop_days', 'net_pay'],
        ]), false)['lines']->take(5)->map(function ($line) {
            return [
                'name' => $line['values']['employee_name'],
                'department' => $line['values']['department'],
                'days' => (float) $line['values']['lop_days'],
            ];
        })->values()->all();
    }

    private function recentIncrements(): array
    {
        return $this->engine->run($this->engine->normalize([
            'dataset' => 'increment_history',
            'date_from' => Carbon::today()->subYear()->toDateString(), 'date_to' => Carbon::today()->toDateString(),
            'conditions' => [['column' => 'change_type', 'op' => 'eq', 'value' => 'Increment']],
            'sort_by' => 'effective_from', 'sort_dir' => 'desc',
            'columns' => ['employee_name', 'effective_from', 'gross_increase', 'gross_increase_percent'],
        ]), false)['lines']->take(5)->map(function ($line) {
            return [
                'name' => $line['values']['employee_name'],
                'date' => Carbon::parse($line['values']['effective_from'])->format('d M Y'),
                'amount' => (float) $line['values']['gross_increase'],
                'percent' => $line['values']['gross_increase_percent'],
            ];
        })->values()->all();
    }

    /**
     * @param  float|int|string|null  $before
     */
    private function change(float $now, $before): ?float
    {
        return $before ? round(($now - (float) $before) / (float) $before * 100, 1) : null;
    }

    private function todayLeaves(): Collection
    {
        $today = Carbon::today()->toDateString();

        return LeaveRequest::with(['employee', 'leaveType'])
            ->where('status', '!=', PayrollConstants::LEAVE_REJECTED)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderBy('status')
            ->get();
    }
}
