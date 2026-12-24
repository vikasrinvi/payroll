<?php

namespace App\Repositories;

use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Support\Money;
use App\Support\PayrollConstants;
use App\Support\PayrollSync;
use Illuminate\Validation\ValidationException;

/**
 * Loans & salary advances: their monthly EMI is cut from salary from the start month until the
 * balance is nil. Every change brings the employee's unreleased salaries up to date.
 */
class EmployeeLoanRepository
{
    private PayrollSync $sync;

    public function __construct(PayrollSync $sync)
    {
        $this->sync = $sync;
    }

    public function create(array $data): EmployeeLoan
    {
        $loan = EmployeeLoan::create($data);
        $this->sync->touchDrafts($loan->employee_id);

        return $loan;
    }

    public function update(EmployeeLoan $loan, array $data): EmployeeLoan
    {
        // The amount cannot go below what salaries have already recovered.
        $recovered = $loan->recovered();
        if ((float) $data['amount'] < $recovered) {
            throw ValidationException::withMessages(['amount' => __('messages.loans.below_recovered', ['amount' => Money::format($recovered)])]);
        }
        if ((int) $data['employee_id'] !== (int) $loan->employee_id && $loan->recoveries()->exists()) {
            throw ValidationException::withMessages(['employee_id' => __('messages.loans.employee_locked')]);
        }

        $before = $loan->employee_id;
        $loan->update($data);
        $this->sync->touchDrafts($before);
        $this->sync->touchDrafts($loan->employee_id);

        return $loan;
    }

    public function delete(EmployeeLoan $loan): void
    {
        // Recovered in a transferred salary: it stays for the record (close it instead).
        $paid = $loan->recoveries()->whereHas('payrollEmployee', function ($query) {
            // Untransferred salaries keep their EMIs as paid too.
            $query->where('status', PayrollConstants::PAYROLL_PAID)->orWhereNotNull('untransferred_at');
        })->exists();
        if ($paid) {
            throw ValidationException::withMessages(['loan' => __('messages.loans.has_recoveries')]);
        }
        $loan->recoveries()->delete();
        $loan->delete();
        $this->sync->touchDrafts($loan->employee_id);
    }

    /** Everything the Loans & Advances page shows. */
    public function pageData(): array
    {
        $loans = EmployeeLoan::with(['employee', 'recoveries'])
            ->orderByRaw('status = ? DESC', [EmployeeLoan::STATUS_ACTIVE])
            ->orderByDesc('start_month')
            ->orderByDesc('id')
            ->get();
        $open = $loans->where('status', '!=', EmployeeLoan::STATUS_CLOSED);

        return [
            'loans' => $loans,
            // Working employees, and anyone who already has a loan here (e.g. separated, for its record).
            'employeeOptions' => Employee::where(function ($query) use ($loans) {
                $query->where('status', '!=', PayrollConstants::EMPLOYEE_SEPARATED)->orWhereIn('id', $loans->pluck('employee_id'));
            })->orderBySerial()->get(['id', 'serial_no', 'employee_code', 'name'])
                ->mapWithKeys(function (Employee $employee) {
                    return [$employee->id => $employee->employee_code . ' - ' . $employee->name];
                })->all(),
            'totals' => [
                'given' => round((float) $open->sum('amount'), 2),
                'balance' => round($open->sum(function (EmployeeLoan $loan) {
                    return $loan->balance();
                }), 2),
                'emi' => round($loans->filter(function (EmployeeLoan $loan) {
                    return $loan->status === EmployeeLoan::STATUS_ACTIVE && $loan->balance() > 0;
                })->sum(function (EmployeeLoan $loan) {
                    return min((float) $loan->emi_amount, $loan->balance());
                }), 2),
            ],
        ];
    }
}
