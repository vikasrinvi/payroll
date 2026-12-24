<?php

namespace App\Support;

use App\Models\PayrollEmployee;
use App\Models\SalaryAdjustment;
use App\Repositories\PayrollRunRepository;
use App\Repositories\SalaryAdjustmentRepository;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Keeps salary in step with attendance, leave and salary changes.
 *
 * Any change (attendance sheet, quick attendance, leave approved / cancelled, holiday, weekly off,
 * Salary Master, joining date, PF / ESIC) marks the employee's month here; at the end of the
 * request (middleware SyncPayroll) each marked month that has a salary is brought up to date:
 *  - salary not transferred yet: recalculated;
 *  - salary already transferred: worked out again and compared with what was paid (and the
 *    corrections already made); the difference becomes an automatic correction, paid or
 *    recovered in the next month that is not transferred. A later change updates that pending
 *    correction. Every step is in the Activity Log.
 */
class PayrollSync
{
    /** "employee id|Y-m" => true */
    private array $pending = [];

    /** Y-m => true: every employee with a salary in that month */
    private array $months = [];

    /** employee id => [from Y-m, to Y-m|null]: every month with a salary in that range */
    private array $ranges = [];

    /** employee id => true (0 = everyone): salaries not transferred yet, any month */
    private array $drafts = [];

    private bool $running = false;

    private int $paused = 0;

    /**
     * @param  \DateTimeInterface|string|null  $date
     */
    public function touch(int $employeeId, $date): void
    {
        if ($this->accepting() && $employeeId > 0 && $date) {
            $this->pending[$employeeId . '|' . Carbon::parse($date)->format('Y-m')] = true;
        }
    }

    /**
     * @param  \DateTimeInterface|string|null  $from
     * @param  \DateTimeInterface|string|null  $to
     */
    public function touchRange(int $employeeId, $from, $to): void
    {
        if (! $this->accepting()) {
            return;
        }
        $cursor = Carbon::parse($from)->startOfMonth();
        $end = Carbon::parse($to ?: $from)->startOfMonth();
        for ($i = 0; $cursor->lte($end) && $i < 240; $i++, $cursor->addMonthNoOverflow()) {
            $this->touch($employeeId, $cursor);
        }
    }

    /**
     * A change for everyone on a date (holiday moved / removed).
     *
     * @param  \DateTimeInterface|string|null  $date
     */
    public function touchMonth($date): void
    {
        if ($this->accepting() && $date) {
            $this->months[Carbon::parse($date)->format('Y-m')] = true;
        }
    }

    /**
     * A change from a date on (Salary Master, joining date, PF / ESIC): every month with a salary from then.
     *
     * @param  \DateTimeInterface|string|null  $from
     * @param  \DateTimeInterface|string|null  $to
     */
    public function touchEmployeeFrom(int $employeeId, $from, $to = null): void
    {
        if ($this->accepting() && $employeeId > 0) {
            $this->ranges[$employeeId] = [Carbon::parse($from ?: '2000-01-01')->format('Y-m'), $to ? Carbon::parse($to)->format('Y-m') : null];
        }
    }

    /**
     * A change that applies from now on (weekly off, PF / ESIC type, status, weekly off rule):
     * only salaries not transferred yet are recalculated; transferred months stay as paid.
     * Employee id 0 = every employee.
     */
    public function touchDrafts(int $employeeId = 0): void
    {
        if ($this->accepting()) {
            $this->drafts[$employeeId] = true;
        }
    }

    /** Runs $callback without syncing (e.g. the first import of old data). */
    public function paused(callable $callback)
    {
        $this->paused++;
        try {
            return $callback();
        } finally {
            $this->paused--;
        }
    }

    public function hasPending(): bool
    {
        return $this->pending || $this->months || $this->ranges || $this->drafts;
    }

    /**
     * Many salaries to bring up to date (a whole sheet, a month for everyone): better done in the
     * background than while the page waits (see middleware SyncPayroll).
     */
    public function isLarge(int $limit = 25): bool
    {
        return $this->months || isset($this->drafts[0])
            || count($this->pending) + count($this->ranges) + count($this->drafts) > $limit;
    }

    /** The marked work, taken out (for a background job to do with restore() + flush()). */
    public function takePending(): array
    {
        $state = ['pending' => $this->pending, 'months' => $this->months, 'ranges' => $this->ranges, 'drafts' => $this->drafts];
        $this->pending = $this->months = $this->ranges = $this->drafts = [];

        return $state;
    }

    public function restore(array $state): void
    {
        $this->pending += $state['pending'] ?? [];
        $this->months += $state['months'] ?? [];
        $this->ranges += $state['ranges'] ?? [];
        $this->drafts += $state['drafts'] ?? [];
    }

    /** Brings every marked month up to date. Returns [recalculated, corrections]. */
    public function flush(): array
    {
        if ($this->running || ! $this->hasPending()) {
            return [0, 0];
        }
        $this->running = true;
        $recalculated = 0;
        $corrections = 0;
        try {
            // Every category: a change to something shared (a salary head, a rule) made by a category user
            // still brings the other categories' salaries up to date.
            CategoryAccess::unlimited(function () use (&$recalculated, &$corrections) {
                foreach ($this->rows() as $row) {
                    // Transferred or untransferred: kept as paid, a change becomes a correction in a later month.
                    if ($row->keepsPaidAmounts()) {
                        $corrections += $this->settleDifference($row) ? 1 : 0;
                    } else {
                        app(PayrollRunRepository::class)->recalculateEmployee($row);
                        $recalculated++;
                    }
                }
            });
        } finally {
            $this->pending = $this->months = $this->ranges = $this->drafts = [];
            $this->running = false;
        }

        return [$recalculated, $corrections];
    }

    private function accepting(): bool
    {
        return ! $this->running && $this->paused === 0;
    }

    /** Latest salary row of each marked employee-month, oldest month first. */
    private function rows(): array
    {
        $query = PayrollEmployee::with(['run.period', 'employee'])
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_employees.payroll_run_id')
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payroll_runs.payroll_period_id')
            ->whereNull('payroll_runs.deleted_at')
            ->select('payroll_employees.*', 'payroll_periods.period_key as sync_month', 'payroll_runs.revision as sync_revision')
            ->where(function ($where) {
                foreach (array_keys($this->pending) as $key) {
                    [$employeeId, $month] = explode('|', $key);
                    $where->orWhere(function ($pair) use ($employeeId, $month) {
                        $pair->where('payroll_employees.employee_id', (int) $employeeId)->where('payroll_periods.period_key', $month);
                    });
                }
                if ($this->months) {
                    $where->orWhereIn('payroll_periods.period_key', array_keys($this->months));
                }
                if (isset($this->drafts[0])) {
                    $where->orWhere('payroll_employees.status', '!=', PayrollConstants::PAYROLL_PAID);
                } elseif ($this->drafts) {
                    $where->orWhere(function ($draft) {
                        $draft->whereIn('payroll_employees.employee_id', array_keys($this->drafts))
                            ->where('payroll_employees.status', '!=', PayrollConstants::PAYROLL_PAID);
                    });
                }
                foreach ($this->ranges as $employeeId => [$from, $to]) {
                    $where->orWhere(function ($range) use ($employeeId, $from, $to) {
                        $range->where('payroll_employees.employee_id', $employeeId)->where('payroll_periods.period_key', '>=', $from)
                            ->when($to, function ($query) use ($to) {
                                $query->where('payroll_periods.period_key', '<=', $to);
                            });
                    });
                }
            })
            ->orderBy('payroll_periods.period_key')
            ->orderByDesc('payroll_runs.revision');

        $latest = [];
        foreach ($query->get() as $row) {
            $key = $row->employee_id . '|' . $row->sync_month;
            $latest[$key] = $latest[$key] ?? $row;
        }

        return array_values($latest);
    }

    /** Transferred month: the difference between the correct salary now and what was paid becomes a correction. */
    private function settleDifference(PayrollEmployee $row): bool
    {
        $runs = app(PayrollRunRepository::class);
        $adjustments = app(SalaryAdjustmentRepository::class);
        $month = $row->run->period->period_key;
        $trial = $runs->trialCalculation($row);
        $paid = round((float) $row->net_pay, 2);
        // Only automatic corrections count: a manual one was made for its own reason (advance, bonus…) and stays as it is.
        $already = round((float) SalaryAdjustment::where('employee_id', $row->employee_id)->where('from_month', $month)->where('is_auto', true)->sum('amount'), 2);
        $difference = round($trial['net_pay'] - $paid - $already, 2);
        if (abs($difference) < 0.01) {
            return false;
        }

        $days = function ($value) {
            return rtrim(rtrim(number_format((float) $value, 1), '0'), '.');
        };

        return (bool) DB::transaction(function () use ($row, $runs, $adjustments, $month, $trial, $paid, $difference, $days) {
            // A correction not settled yet is updated; a settled one stays as history and a new one is added.
            $pending = SalaryAdjustment::where('employee_id', $row->employee_id)->where('from_month', $month)->where('is_auto', true)
                ->orderByDesc('id')->get()
                ->first(function (SalaryAdjustment $adjustment) use ($runs) {
                    return ! $runs->isTransferred($adjustment->employee_id, $adjustment->apply_month);
                });
            $reason = __('messages.salary_adjustment.auto_reason', [
                'paid_days' => $days($row->payable_days), 'paid' => Money::format($paid),
                'days' => $days($trial['payable_days']), 'correct' => Money::format($trial['net_pay']),
            ]);

            if ($pending) {
                $amount = round($pending->amount + $difference, 2);
                if (abs($amount) < 0.01) {
                    $pending->delete();
                } else {
                    $pending->update(['amount' => $amount, 'reason' => $reason]);
                }
                $applyMonth = $pending->apply_month;
            } else {
                $applyMonth = $adjustments->defaultApplyMonth($row->employee_id, $month);
                SalaryAdjustment::create([
                    'employee_id' => $row->employee_id,
                    'from_month' => $month,
                    'apply_month' => $applyMonth,
                    'amount' => $difference,
                    'reason' => $reason,
                    'is_auto' => true,
                    'created_by' => optional(auth()->user())->id,
                ]);
            }
            $runs->refreshDraftOf($row->employee_id, $applyMonth);

            return true;
        });
    }
}
