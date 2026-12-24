<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Once an employee's salary for a month is transferred, their attendance for that
 * month is final: nothing (sheet, quick entry, single entry, leave, holiday) may change it.
 */
class AttendanceLock
{
    /** month (Y-m) => [employee id => true] */
    private array $locked = [];

    /** employee id => Employee (joining date) for this request */
    private array $joining = [];

    /** Whether transferred months are locked at all (payroll_rules.lock_attendance_after_transfer). */
    public function enabled(): bool
    {
        return (bool) config('payroll.payroll_rules.lock_attendance_after_transfer', false);
    }

    /** Employee ids whose attendance of this month (Y-m) may not change. */
    public function lockedEmployeeIds(string $month): array
    {
        return $this->enabled() ? $this->transferredEmployeeIds($month) : [];
    }

    /** Employee ids whose salary for this month (Y-m) is transferred. */
    public function transferredEmployeeIds(string $month): array
    {
        if (! array_key_exists($month, $this->locked)) {
            // An untransferred salary is kept as paid: its attendance stays locked the same way.
            $this->locked[$month] = PayrollEmployee::where(function ($query) {
                $query->where('status', PayrollConstants::PAYROLL_PAID)->orWhereNotNull('untransferred_at');
            })
                ->whereHas('run.period', function ($query) use ($month) {
                    $query->where('period_key', $month);
                })
                ->pluck('employee_id')
                ->mapWithKeys(function ($id) {
                    return [(int) $id => true];
                })
                ->all();
        }

        return array_keys($this->locked[$month]);
    }

    /**
     * @param  \DateTimeInterface|string  $date
     */
    public function isLocked(int $employeeId, $date): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        $month = Carbon::parse($date)->format('Y-m');
        $this->lockedEmployeeIds($month);

        return isset($this->locked[$month][$employeeId]);
    }

    /**
     * Locked months (Y-m) of this employee between two dates.
     *
     * @param  \DateTimeInterface|string  $from
     * @param  \DateTimeInterface|string|null  $to
     */
    public function lockedMonths(int $employeeId, $from, $to = null): array
    {
        $months = [];
        $cursor = Carbon::parse($from)->startOfMonth();
        $end = Carbon::parse($to ?: $from)->startOfMonth();
        if ($cursor->gt($end)) {
            [$cursor, $end] = [$end, $cursor];
        }
        for (; $cursor->lte($end); $cursor->addMonthNoOverflow()) {
            if ($this->isLocked($employeeId, $cursor)) {
                $months[] = $cursor->format('M Y');
            }
        }

        return $months;
    }

    /**
     * Stops the change with a clear message when any of these dates is in a transferred month.
     *
     * @param  \DateTimeInterface|string  $from
     * @param  \DateTimeInterface|string|null  $to
     */
    public function assertUnlocked(int $employeeId, $from, $to = null, string $field = 'attendance_date'): void
    {
        $months = $this->lockedMonths($employeeId, $from, $to);
        if (! $months) {
            return;
        }

        $employee = Employee::find($employeeId, ['id', 'employee_code', 'name']);
        throw ValidationException::withMessages([
            $field => __('messages.attendance.locked', [
                'name' => $employee ? $employee->employee_code . ' - ' . $employee->name : '#' . $employeeId,
                'months' => implode(', ', $months),
            ]),
        ]);
    }

    /**
     * Attendance and leave start on the joining date: nothing may be marked before it.
     *
     * @param  \DateTimeInterface|string  $date
     */
    public function assertAfterJoining(int $employeeId, $date, string $field = 'attendance_date'): void
    {
        if (! array_key_exists($employeeId, $this->joining)) {
            $employee = Employee::find($employeeId, ['id', 'employee_code', 'name', 'joining_date']);
            $this->joining[$employeeId] = $employee;
        }
        $employee = $this->joining[$employeeId];
        if (! $employee || ! $employee->joining_date || ! $date) {
            return;
        }
        if (Carbon::parse($date)->startOfDay()->lt($employee->joining_date->copy()->startOfDay())) {
            throw ValidationException::withMessages([
                $field => __('messages.attendance.before_joining', [
                    'name' => $employee->employee_code . ' - ' . $employee->name,
                    'date' => $employee->joining_date->format('d M Y'),
                ]),
            ]);
        }
    }

    /** Salary status changed (transfer / back to draft): look it up again. */
    public function forget(): void
    {
        $this->locked = [];
        $this->joining = [];
    }
}
