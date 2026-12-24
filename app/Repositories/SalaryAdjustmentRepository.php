<?php

namespace App\Repositories;

use App\Models\PayrollEmployee;
use App\Models\SalaryAdjustment;
use App\Support\Money;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrections of transferred salaries. If attendance or salary was corrected after the
 * transfer, the employee got too much or too little: the difference is paid extra (arrears)
 * or recovered in a later month's salary, with the reason shown on that payslip.
 */
class SalaryAdjustmentRepository
{
    private PayrollRunRepository $runs;

    public function __construct(PayrollRunRepository $runs)
    {
        $this->runs = $runs;
    }

    /** Paid vs. correct salary of a transferred month, and what is still to be adjusted. */
    public function difference(PayrollEmployee $row): array
    {
        $row->loadMissing(['run.period', 'employee']);
        $this->assertTransferred($row);
        $month = $row->run->period->period_key;
        $trial = $this->runs->trialCalculation($row);
        $paid = round((float) $row->net_pay, 2);
        $already = round((float) SalaryAdjustment::where('employee_id', $row->employee_id)->where('from_month', $month)->sum('amount'), 2);
        $difference = round($trial['net_pay'] - $paid - $already, 2);
        $days = function ($value) {
            return rtrim(rtrim(number_format((float) $value, 1), '0'), '.');
        };

        return [
            'paid' => $paid,
            'correct' => $trial['net_pay'],
            'already' => $already,
            'difference' => $difference,
            'summary' => __('messages.salary_adjustment.summary', [
                'paid' => Money::format($paid), 'paid_days' => $days($row->payable_days),
                'correct' => Money::format($trial['net_pay']), 'correct_days' => $days($trial['payable_days']),
                'already' => Money::format($already), 'difference' => ($difference > 0 ? '+' : '') . Money::format($difference),
            ]),
            'record' => [
                'adjustment_type' => $difference < 0 ? 'recover' : 'extra',
                'amount' => abs($difference) > 0 ? abs($difference) : '',
                'apply_month' => $this->defaultApplyMonth($row->employee_id, $month),
                'reason' => '',
            ],
        ];
    }

    /** First month after the corrected one whose salary is not transferred yet. */
    public function defaultApplyMonth(int $employeeId, string $fromMonth): string
    {
        $cursor = Carbon::createFromFormat('Y-m', $fromMonth)->startOfMonth()->addMonthNoOverflow();
        for ($i = 0; $i < 36 && $this->runs->isTransferred($employeeId, $cursor->format('Y-m')); $i++) {
            $cursor->addMonthNoOverflow();
        }

        return $cursor->format('Y-m');
    }

    public function create(PayrollEmployee $row, array $data): SalaryAdjustment
    {
        $row->loadMissing(['run.period', 'employee']);
        $this->assertTransferred($row);
        $fromMonth = $row->run->period->period_key;
        $applyMonth = $data['apply_month'];

        if ($applyMonth <= $fromMonth) {
            throw ValidationException::withMessages(['apply_month' => __('messages.salary_adjustment.apply_after', ['month' => SalaryAdjustment::monthLabel($fromMonth)])]);
        }
        if ($this->runs->isTransferred($row->employee_id, $applyMonth)) {
            throw ValidationException::withMessages(['apply_month' => __('messages.salary_adjustment.apply_transferred', ['month' => SalaryAdjustment::monthLabel($applyMonth)])]);
        }

        $amount = round((float) $data['amount'], 2) * ($data['adjustment_type'] === 'recover' ? -1 : 1);

        return DB::transaction(function () use ($row, $fromMonth, $applyMonth, $amount, $data) {
            $adjustment = SalaryAdjustment::create([
                'employee_id' => $row->employee_id,
                'from_month' => $fromMonth,
                'apply_month' => $applyMonth,
                'amount' => $amount,
                'reason' => trim($data['reason']),
                'created_by' => optional(auth()->user())->id,
            ]);
            $this->runs->refreshDraftOf($row->employee_id, $applyMonth);

            return $adjustment;
        });
    }

    public function delete(SalaryAdjustment $adjustment): void
    {
        if ($this->runs->isTransferred($adjustment->employee_id, $adjustment->apply_month)) {
            throw ValidationException::withMessages(['adjustment' => __('messages.salary_adjustment.already_settled', ['month' => SalaryAdjustment::monthLabel($adjustment->apply_month)])]);
        }

        DB::transaction(function () use ($adjustment) {
            $adjustment->delete();
            $this->runs->refreshDraftOf($adjustment->employee_id, $adjustment->apply_month);
        });
    }

    /** Corrections made for this month's salaries or settled in this month, for the Salary Register. */
    public function forMonth(string $month): Collection
    {
        return SalaryAdjustment::with(['employee', 'creator'])
            ->where(function ($query) use ($month) {
                $query->where('from_month', $month)->orWhere('apply_month', $month);
            })
            // Employees in Sr. No. order (those without one last, by code), each one's corrections oldest first.
            ->join('employees', 'employees.id', '=', 'salary_adjustments.employee_id')
            ->orderByRaw('employees.serial_no IS NULL')->orderBy('employees.serial_no')->orderBy('employees.employee_code')
            ->orderBy('salary_adjustments.id')
            ->select('salary_adjustments.*')
            ->get()
            ->each(function (SalaryAdjustment $adjustment) {
                $adjustment->setAttribute('is_settled', $this->runs->isTransferred($adjustment->employee_id, $adjustment->apply_month));
            });
    }

    private function assertTransferred(PayrollEmployee $row): void
    {
        // Transferred, or untransferred (kept as paid): a correction goes to a later month.
        if (! $row->keepsPaidAmounts()) {
            throw ValidationException::withMessages(['salary' => __('messages.salary_adjustment.not_transferred')]);
        }
    }
}
