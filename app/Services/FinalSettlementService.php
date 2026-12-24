<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeeLoanRecovery;
use App\Models\FinalSettlement;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Repositories\AttendanceRepository;
use App\Support\PayrollConstants;
use App\Support\SalaryStructure;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Full & Final settlement of a separated employee:
 *   + leave encashment   = encashable leave balance x (Basic + DA) ÷ 26
 *   + gratuity           = 15/26 x (Basic + DA) x years, after 5 years (a part year above 6 months counts)
 *   + other earnings
 *   - notice period short = missing days x gross ÷ 30
 *   - loan / advance balance
 *   - other deductions
 * HR can change the leave days, notice days, gratuity and the other items before settling.
 */
class FinalSettlementService
{
    private AttendanceRepository $attendance;

    public function __construct(AttendanceRepository $attendance)
    {
        $this->attendance = $attendance;
    }

    /** Starting figures for an employee (what the form shows before HR changes anything). */
    public function defaults(Employee $employee): array
    {
        $rules = config('payroll.payroll_rules.final_settlement');
        $separation = $this->separationDate($employee);

        return [
            'leave_days' => $this->leaveBalance($employee, $separation),
            'notice_days_required' => (int) $rules['notice_days'],
            'notice_days_served' => $this->noticeServed($employee, $separation),
            'gratuity_mode' => 'auto',
            'other_earnings' => 0,
            'other_earnings_note' => null,
            'other_deductions' => 0,
            'other_deductions_note' => null,
            'remarks' => null,
        ];
    }

    /** All figures for these inputs (nothing is saved). */
    public function calculate(Employee $employee, array $input): array
    {
        $rules = config('payroll.payroll_rules.final_settlement');
        $separation = $this->separationDate($employee);
        $salary = SalaryStructure::at($employee, $separation) ?: SalaryStructure::latest($employee);
        if (! $salary) {
            throw ValidationException::withMessages(['employee' => __('messages.settlement.no_salary', ['name' => $employee->name])]);
        }

        $gross = round((float) $salary->gross_monthly, 2);
        $basicDa = round((float) $salary->basic_monthly + (float) $salary->da_monthly, 2);

        $leaveDays = round(max(0, (float) $input['leave_days']), 2);
        $leaveEncashment = round($leaveDays * $basicDa / (float) $rules['leave_encash_day_basis'], 2);

        // Service and gratuity.
        $joined = Carbon::parse($employee->joining_date)->startOfDay();
        $service = $joined->diff($separation->copy()->addDay());
        $serviceYears = round($service->y + $service->m / 12 + $service->d / 365, 2);
        $gratuityYears = $service->y + ($service->m > 6 || ($service->m === 6 && $service->d > 0) ? 1 : 0);
        $mode = $input['gratuity_mode'] ?? 'auto';
        $eligible = $mode === 'yes' || ($mode === 'auto' && $service->y >= (int) $rules['gratuity_min_years']);
        $gratuity = $eligible
            ? min((float) $rules['gratuity_max'], round($basicDa * (float) $rules['gratuity_days_per_year'] / (float) $rules['gratuity_day_basis'] * $gratuityYears))
            : 0.0;

        // Notice period short.
        $required = max(0, (int) $input['notice_days_required']);
        $served = max(0, (int) $input['notice_days_served']);
        $short = max(0, $required - $served);
        $noticeRecovery = round($short * $gross / (float) $rules['notice_day_basis']);

        $loans = EmployeeLoan::with('recoveries')->where('employee_id', $employee->id)->where('status', '!=', EmployeeLoan::STATUS_CLOSED)->get();
        $loanRecovery = round($loans->sum(function (EmployeeLoan $loan) {
            return $loan->balance();
        }), 2);

        $otherEarnings = round(max(0, (float) ($input['other_earnings'] ?? 0)), 2);
        $otherDeductions = round(max(0, (float) ($input['other_deductions'] ?? 0)), 2);
        $net = round($leaveEncashment + $gratuity + $otherEarnings - $noticeRecovery - $loanRecovery - $otherDeductions, 2);

        return [
            'employee_id' => $employee->id,
            'separation_date' => $separation->toDateString(),
            'monthly_gross' => $gross,
            'monthly_basic_da' => $basicDa,
            'leave_days' => $leaveDays,
            'leave_encashment' => $leaveEncashment,
            'service_years' => $serviceYears,
            'gratuity_years' => $eligible ? $gratuityYears : 0,
            'gratuity' => $gratuity,
            'notice_days_required' => $required,
            'notice_days_served' => $served,
            'notice_recovery' => $noticeRecovery,
            'loan_recovery' => $loanRecovery,
            'other_earnings' => $otherEarnings,
            'other_earnings_note' => $input['other_earnings_note'] ?? null,
            'other_deductions' => $otherDeductions,
            'other_deductions_note' => $input['other_deductions_note'] ?? null,
            'net_payable' => $net,
            'remarks' => $input['remarks'] ?? null,
            'meta' => [
                'gratuity_mode' => $mode,
                'service' => ['years' => $service->y, 'months' => $service->m, 'days' => $service->d],
                'leave_day_rate' => round($basicDa / (float) $rules['leave_encash_day_basis'], 2),
                'notice_day_rate' => round($gross / (float) $rules['notice_day_basis'], 2),
                'notice_short_days' => $short,
                'loans' => $loans->map(function (EmployeeLoan $loan) {
                    return ['id' => $loan->id, 'type' => $loan->typeLabel(), 'amount' => (float) $loan->amount, 'balance' => $loan->balance()];
                })->filter(function ($loan) {
                    return $loan['balance'] > 0;
                })->values()->all(),
                'rules' => $rules,
            ],
        ];
    }

    /** Saves (or updates) the draft. */
    public function save(Employee $employee, array $input): FinalSettlement
    {
        $settlement = $this->forEmployee($employee);
        if ($settlement && $settlement->isSettled()) {
            throw ValidationException::withMessages(['settlement' => __('messages.settlement.already_settled')]);
        }
        $figures = $this->calculate($employee, $input) + ['status' => FinalSettlement::STATUS_DRAFT];

        return $settlement ? tap($settlement)->update($figures) : FinalSettlement::create($figures);
    }

    /**
     * Settles: worked out again with the saved inputs (loans may have changed), locked, and every
     * open loan / advance is closed with its balance recovered here.
     */
    public function settle(FinalSettlement $settlement): FinalSettlement
    {
        return DB::transaction(function () use ($settlement) {
            $settlement = FinalSettlement::lockForUpdate()->findOrFail($settlement->id);
            if ($settlement->isSettled()) {
                throw ValidationException::withMessages(['settlement' => __('messages.settlement.already_settled')]);
            }
            $employee = $settlement->employee;
            $unpaid = PayrollEmployee::where('employee_id', $employee->id)->where('status', '!=', PayrollConstants::PAYROLL_PAID)->exists();
            if ($unpaid) {
                throw ValidationException::withMessages(['settlement' => __('messages.settlement.salary_pending', ['name' => $employee->name])]);
            }

            $figures = $this->calculate($employee, $this->inputsOf($settlement));
            $settlement->update($figures + ['status' => FinalSettlement::STATUS_SETTLED, 'settled_at' => now(), 'settled_by' => auth()->id()]);

            EmployeeLoan::with('recoveries')->where('employee_id', $employee->id)->where('status', '!=', EmployeeLoan::STATUS_CLOSED)->get()
                ->each(function (EmployeeLoan $loan) {
                    $balance = $loan->balance();
                    if ($balance > 0) {
                        EmployeeLoanRecovery::create(['employee_loan_id' => $loan->id, 'month' => EmployeeLoanRecovery::FINAL_SETTLEMENT, 'amount' => $balance]);
                    }
                    $loan->update(['status' => EmployeeLoan::STATUS_CLOSED]);
                });

            return $settlement->fresh();
        });
    }

    public function forEmployee(Employee $employee): ?FinalSettlement
    {
        return FinalSettlement::where('employee_id', $employee->id)->latest('id')->first();
    }

    /** The inputs a saved settlement was made with (for the form and for settling). */
    public function inputsOf(FinalSettlement $settlement): array
    {
        return [
            'leave_days' => (float) $settlement->leave_days,
            'notice_days_required' => $settlement->notice_days_required,
            'notice_days_served' => $settlement->notice_days_served,
            'gratuity_mode' => $settlement->meta['gratuity_mode'] ?? 'auto',
            'other_earnings' => (float) $settlement->other_earnings,
            'other_earnings_note' => $settlement->other_earnings_note,
            'other_deductions' => (float) $settlement->other_deductions,
            'other_deductions_note' => $settlement->other_deductions_note,
            'remarks' => $settlement->remarks,
        ];
    }

    /** Last working day; an employee still on notice is worked out as of today. */
    private function separationDate(Employee $employee): Carbon
    {
        return Carbon::parse($employee->separation_date ?: Carbon::today())->startOfDay();
    }

    /** Unused encashable leave (EL) of the separation year. */
    private function leaveBalance(Employee $employee, Carbon $separation): float
    {
        $codes = config('payroll.payroll_rules.final_settlement.leave_encash_codes', ['EL']);

        return round((float) $this->attendance->leaveBalancesForEmployee($employee, $separation->year)
            ->filter(function (array $balance) use ($codes) {
                return $balance['type'] instanceof LeaveType && in_array($balance['type']->code, $codes, true);
            })
            ->sum('remaining'), 2);
    }

    /** Days from the notice date to the last working day (both counted); none without a notice date. */
    private function noticeServed(Employee $employee, Carbon $separation): int
    {
        if (! $employee->notice_date) {
            return 0;
        }
        $notice = Carbon::parse($employee->notice_date)->startOfDay();

        return $notice->lte($separation) ? $notice->diffInDays($separation) + 1 : 0;
    }
}
