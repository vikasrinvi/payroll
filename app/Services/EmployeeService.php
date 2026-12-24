<?php

namespace App\Services;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Repositories\AttendanceRepository;
use App\Repositories\EmployeeRepository;
use App\Services\PayrollPolicyService;
use App\Support\SalaryStructure;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    private EmployeeRepository $employees;
    private AttendanceRepository $attendance;
    private PayrollPolicyService $payrollPolicy;

    public function __construct(
        EmployeeRepository $employees,
        AttendanceRepository $attendance,
        PayrollPolicyService $payrollPolicy
    )
    {
        $this->employees = $employees;
        $this->attendance = $attendance;
        $this->payrollPolicy = $payrollPolicy;
    }

    /**
     * Removes the employees that have no salary, loan, settlement or login; the others are kept with the reason.
     *
     * @return array ['deleted' => removed count, 'kept' => list of "code name" reasons]
     */
    public function bulkDelete(array $ids): array
    {
        $salary = $this->employees->idsWithRecordsIn('payroll_employees', $ids);
        $loan = $this->employees->idsWithRecordsIn('employee_loans', $ids);
        $settlement = $this->employees->idsWithRecordsIn('final_settlements', $ids);
        $kept = [];
        $deleted = [];
        foreach ($this->employees->byIdsInSerialOrder($ids) as $employee) {
            $name = $employee->employee_code . ' ' . $employee->name;
            $reason = isset($salary[$employee->id]) ? 'salary' : (isset($loan[$employee->id]) ? 'loan'
                : (isset($settlement[$employee->id]) ? 'settlement' : ($employee->user_id ? 'login' : null)));
            if ($reason) {
                $kept[] = __('messages.employee.bulk_kept_' . $reason, ['name' => $name]);
            } else {
                $deleted[] = $employee;
            }
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($deleted) {
            foreach ($deleted as $employee) {
                $employee->delete();
            }
        });

        return ['deleted' => count($deleted), 'kept' => $kept];
    }

    public function create(array $data): Employee
    {
        return $this->employees->create($data);
    }

    public function update(Employee $employee, array $data): Employee
    {
        $employee = $this->employees->update($employee, $data);
        $this->employees->syncLinkedUserProfile($employee, $data);

        return $employee;
    }

    public function createLogin(Employee $employee, array $data): void
    {
        if (! $employee->email) {
            throw ValidationException::withMessages([
                'email' => __('messages.employee.email_required_for_login'),
            ]);
        }

        $existingUser = $this->employees->findUserByEmail($employee->email);
        if ($existingUser && $existingUser->email === config('payroll_permissions.admin_user.email')) {
            throw ValidationException::withMessages([
                'email' => __('messages.employee.admin_cannot_link'),
            ]);
        }

        $user = $existingUser ?: $this->employees->createLoginUser([
            'name' => $employee->name,
            'email' => $employee->email,
            'password' => Hash::make($data['password']),
        ]);

        $linkedEmployee = $this->employees->linkedEmployeeForUser($user, $employee);
        if ($linkedEmployee) {
            throw ValidationException::withMessages([
                'email' => __('messages.employee.login_already_linked'),
            ]);
        }

        // Linked first, so the role is checked against this employee's category.
        \Illuminate\Support\Facades\DB::transaction(function () use ($employee, $user, $data) {
            $this->employees->linkLoginUser($employee, $user);
            app(\App\Repositories\RbacRepository::class)->syncUserRole($user, (int) $data['role_id']);
        });
    }

    public function markSeparated(Employee $employee): Employee
    {
        return $this->employees->markSeparated($employee);
    }

    public function historyData(Employee $employee, string $selectedMonth): array
    {
        $month = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth();
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $financialYearStart = $month->month >= 4
            ? Carbon::create($month->year, 4, 1)->startOfDay()
            : Carbon::create($month->year - 1, 4, 1)->startOfDay();
        $financialYearEnd = $financialYearStart->copy()->addYear()->subDay();
        $payrolls = PayrollEmployee::with(['employee.department', 'employee.company', 'run.period', 'items'])
            ->where('employee_id', $employee->id)
            ->whereHas('run.period')
            ->get()
            ->sortByDesc(function (PayrollEmployee $payrollEmployee) {
                return optional(optional($payrollEmployee->run)->period)->period_key;
            })
            ->values();
        // Every salary change (newest first); the current one is the salary in force today.
        $salaryHistories = SalaryStructure::timeline($employee, $employee->salaryRates()->with('head')->get())->reverse()->values();
        $currentSalary = SalaryStructure::at($employee, Carbon::today()) ?: $salaryHistories->first();

        return [
            'employee' => $employee->load(['department', 'company']),
            'salaryHistories' => $salaryHistories,
            'currentSalary' => $currentSalary,
            'selectedMonth' => $selectedMonth,
            'monthSummary' => $this->payrollPolicy->monthSummary($employee, $start, $end),
            'attendanceDays' => $this->payrollPolicy->dailyAttendance($employee, $start, $end, null, null, true),
            'attendanceEntries' => AttendanceEntry::where('employee_id', $employee->id)
                ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
                ->orderBy('attendance_date')
                ->get(),
            'payrolls' => $payrolls,
            'latestPayroll' => $payrolls->first(),
            'leaveBalances' => $this->attendance->leaveBalancesForEmployee($employee, $month->year),
            'financialYearStart' => $financialYearStart,
            'financialYearEnd' => $financialYearEnd,
            'bonusPlan' => $this->bonusPlan($currentSalary, $financialYearStart, $financialYearEnd),
            'pfRule' => $this->pfRule($month),
        ];
    }

    private function bonusPlan(?SalaryStructure $salary, Carbon $financialYearStart, Carbon $financialYearEnd): array
    {
        $bonus = config('payroll.payroll_rules.bonus');
        $basic = $salary ? (float) $salary->basic_monthly : 0;
        $annualBasic = $basic * 12;
        $annualProvision = round($annualBasic * (float) $bonus['annual_basic_rate'], 2);
        $rakshaBandhan = round($annualBasic * (float) $bonus['raksha_bandhan_release_rate'], 2);
        $diwali = round($annualBasic * (float) $bonus['diwali_release_rate'], 2);
        $released = $rakshaBandhan + $diwali;

        return [
            'annual_basic' => $annualBasic,
            'annual_provision' => $annualProvision,
            'monthly_provision' => round($annualProvision / 12, 2),
            'raksha_bandhan' => $rakshaBandhan,
            'diwali' => $diwali,
            'released' => $released,
            'balance' => max(0, $annualProvision - $released),
            'financial_year' => $financialYearStart->format('Y') . '-' . $financialYearEnd->format('y'),
        ];
    }

    private function pfRule(Carbon $month): array
    {
        $rules = config('payroll.payroll_rules.pf_rules');
        $current = $rules['current'];
        $effectiveFrom = Carbon::createFromFormat('Y-m', $current['effective_from'])->startOfMonth();

        if ($month->gte($effectiveFrom)) {
            return array_merge($current, ['code' => 'current']);
        }

        return array_merge($rules['old'], ['code' => 'old']);
    }
}
