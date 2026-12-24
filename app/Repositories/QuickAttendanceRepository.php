<?php

namespace App\Repositories;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Support\PayrollConstants;
use App\Support\TableCache;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quick monthly attendance: enter only leave and absent days per employee; every
 * other working day is present. The day-wise attendance is created from them. Dates can be
 * corrected later on the normal attendance sheet.
 */
class QuickAttendanceRepository
{
    private AttendanceRepository $attendance;

    public function __construct(AttendanceRepository $attendance)
    {
        $this->attendance = $attendance;
    }

    /** Everything the quick entry page needs for one month. */
    public function sheet(string $monthValue): array
    {
        [$start, $end] = $this->monthRange($monthValue);
        $leaveTypes = $this->paidLeaveTypes();
        $employees = $this->employees($end);
        $holidays = $this->attendance->activeHolidayDates($start, $end);
        $counts = $this->monthCounts($employees->pluck('id')->all(), $start, $end);
        $balances = $this->monthLeaveBalances($employees, $monthValue);
        $lock = app(\App\Support\AttendanceLock::class);
        $locked = $lock->lockedEmployeeIds($monthValue);
        $transferred = $lock->transferredEmployeeIds($monthValue);

        $rows = $employees->map(function (Employee $employee) use ($start, $end, $holidays, $leaveTypes, $counts, $balances, $locked, $transferred) {
            $days = $this->employeeDays($employee, $start, $end, $holidays);
            $current = $counts[$employee->id] ?? ['present' => 0, 'absent' => 0, 'leave' => []];
            // Unpaid / untyped leave counts as absent here (both cut salary).
            foreach ($current['leave'] as $typeId => $count) {
                if (! $leaveTypes->contains('id', $typeId)) {
                    $current['absent'] += $count;
                }
            }

            return [
                'employee' => $employee,
                'days' => $days,
                'present' => $current['present'],
                'absent' => $current['absent'],
                'leave' => $leaveTypes->mapWithKeys(function (LeaveType $type) use ($current) {
                    return [$type->id => $current['leave'][$type->id] ?? 0];
                })->all(),
                'balance' => $balances[$employee->id],
                'locked' => in_array($employee->id, $locked, true),
                // Salary already paid: changes are settled as an adjustment in a later month.
                'transferred' => in_array($employee->id, $transferred, true),
            ];
        });

        return [
            'selectedMonth' => $monthValue,
            'monthLabel' => $start->format('F Y'),
            'leaveTypes' => $leaveTypes,
            'rows' => $rows,
            'departments' => $employees->pluck('department.name')->filter()->unique()->sort()->values(),
            'categories' => \App\Support\CategoryFilter::options(),
        ];
    }

    /**
     * Saves the totals of every employee whose numbers changed and rebuilds
     * that employee's day-wise attendance for the month. Returns rows saved.
     *
     * @param array $input employee id => ['absent' => n, 'leave' => [type id => n]]; the rest of the working days are present.
     *                     Absent above the working days takes Sundays / holidays too (30-day month, 28 absent = 2 days paid).
     */
    public function save(string $monthValue, array $input, bool $write = true): int
    {
        $sheet = $this->sheet($monthValue);
        [$start, $end] = $this->monthRange($monthValue);
        $holidays = $this->attendance->activeHolidayDates($start, $end);
        $rows = $sheet['rows']->keyBy(function ($row) {
            return $row['employee']->id;
        });
        $errors = [];
        $changes = [];

        foreach ($input as $employeeId => $values) {
            $row = $rows->get((int) $employeeId);
            if (! $row || ! is_array($values)) {
                continue;
            }

            $absent = $this->days($values['absent'] ?? 0);
            $leave = [];
            foreach ($sheet['leaveTypes'] as $type) {
                $leave[$type->id] = $this->days($values['leave'][$type->id] ?? 0);
            }
            $leave = $this->moveExtraEarnedLeave($leave, $sheet['leaveTypes'], $row['balance']);
            // Present is never typed: every working day that is not leave or absent is present.
            // Leave goes on working days (a .5 leave takes a whole date: half leave + half present);
            // a .5 absent takes a whole working date too (half absent + half present);
            // absent takes the working days left, then Sundays / holidays (paid otherwise), then the
            // days after today: up to the whole month, so 31 absent pays nothing.
            $available = count($row['days']['working_dates']);
            // Days absent may take besides the working days: Sundays / holidays, and the days after today.
            $offs = count($row['days']['off_dates']) + count($row['days']['future_dates']);
            $halfLeaves = count(array_filter($leave, function ($days) {
                return fmod($days, 1.0) !== 0.0;
            }));
            $leaveDates = array_sum(array_map('ceil', $leave));
            $halfAbsent = fmod($absent, 1.0) !== 0.0 ? 1 : 0;
            $absentWorking = (int) min(ceil($absent), max(0, $available - $leaveDates));
            $absentOff = (int) ceil($absent) - $absentWorking;
            $fullPresent = max(0, $available - $leaveDates - $absentWorking);
            $present = $fullPresent + ($halfLeaves + $halfAbsent) * 0.5;

            $same = function ($a, $b) {
                return abs((float) $a - (float) $b) < 0.001;
            };
            $unchangedLeave = true;
            foreach ($leave as $typeId => $days) {
                $unchangedLeave = $unchangedLeave && $same($days, $row['leave'][$typeId] ?? 0);
            }
            if ($same($present, $row['present']) && $same($absent, $row['absent']) && $unchangedLeave) {
                continue; // unchanged: keep dates that may have been corrected on the sheet
            }

            $name = $row['employee']->employee_code . ' - ' . $row['employee']->name;
            if ($row['locked']) {
                $errors["rows.$employeeId"] = __('messages.attendance.quick_locked', ['name' => $name]);
                continue;
            }

            // The half day needs a working date: half of a Sunday / holiday or a day to come is not a half day worked.
            if ($halfAbsent && $absentWorking < 1) {
                $errors["rows.$employeeId"] = __('messages.attendance.quick_absent_half_no_day', ['name' => $name]);
                continue;
            }
            if ($leaveDates > $available) {
                $errors["rows.$employeeId"] = __('messages.attendance.quick_too_much_leave', ['name' => $name, 'filled' => array_sum($leave), 'days' => $available]);
                continue;
            }
            if ($absentOff > $offs) {
                $errors["rows.$employeeId"] = __('messages.attendance.quick_too_many_days', ['name' => $name, 'filled' => $absent + array_sum($leave), 'days' => $available + $offs]);
                continue;
            }

            foreach ($sheet['leaveTypes'] as $type) {
                if ($leave[$type->id] > $row['balance'][$type->id]) {
                    $errors["rows.$employeeId.leave.{$type->id}"] = strtoupper((string) $type->code) === LeaveType::EARNED
                        ? __('messages.attendance.quick_leave_total_exceeds', ['name' => $name, 'days' => array_sum($leave)])
                        : __('messages.attendance.quick_leave_exceeds', [
                            'name' => $name,
                            'balance' => $row['balance'][$type->id] + 0,
                            'leave' => $type->code,
                            'days' => $leave[$type->id],
                        ]);
                    continue 2;
                }
            }

            $targets = ['P' => (int) $fullPresent, 'A' => $absentWorking - $halfAbsent, 'AH' => $halfAbsent];
            foreach ($leave as $typeId => $days) {
                $targets['L' . $typeId] = (int) floor($days);
                $targets['H' . $typeId] = fmod($days, 1.0) !== 0.0 ? 1 : 0;
            }
            $changes[] = [$row, $targets, array_keys($leave), $absentOff];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        // Only checking (the page checks first, then the saving runs in the background): how many rows would change.
        if (! $write) {
            return count($changes);
        }

        DB::transaction(function () use ($changes, $start, $end, $holidays) {
            foreach ($changes as [$row, $targets, $leaveIds, $absentOff]) {
                $this->rebuild($row['employee'], $row['days'], $start, $end, $holidays, $targets, $leaveIds, $absentOff);
            }
        });

        if ($changes) {
            TableCache::touch('reports');
        }

        return count($changes);
    }

    /**
     * Brings one employee's month to the new totals by changing as few days as possible:
     * days already marked keep their dates, a type that went down gives back its latest
     * days, and a type that went up takes blank days first, then those given-back days.
     * So a sheet with exact dates only changes where the totals changed.
     * $absentOff Sundays / holidays, then days after today, are absent too (absent above the working days).
     */
    private function rebuild(Employee $employee, array $days, Carbon $start, Carbon $end, array $holidays, array $targets, array $leaveIds, int $absentOff = 0): void
    {
        $offDates = array_keys($days['off_dates']);
        $futureDates = $days['future_dates'];
        $extraDates = array_merge($offDates, $futureDates);
        // Days already absent keep their dates, then Sundays / holidays, then the days after today.
        $offAbsent = AttendanceEntry::where('employee_id', $employee->id)
            ->whereIn('attendance_date', $extraDates)
            ->where('status', PayrollConstants::ATTENDANCE_ABSENT)
            ->orderBy('attendance_date')
            ->pluck('attendance_date')
            ->map(function ($date) {
                return Carbon::parse($date)->toDateString();
            })->all();
        $absentOn = array_slice(array_values(array_unique(array_merge($offAbsent, $extraDates))), 0, $absentOff);

        // Sundays and holidays after joining, same as the monthly sheet (or absent, see above).
        foreach ($days['off_dates'] as $date => $status) {
            $absentHere = in_array($date, $absentOn, true);
            AttendanceEntry::updateOrCreate(['employee_id' => $employee->id, 'attendance_date' => $date], [
                'status' => $absentHere ? PayrollConstants::ATTENDANCE_ABSENT : $status,
                'leave_type_id' => null,
                'leave_day_part' => null,
                'remarks' => $absentHere ? __('messages.attendance.quick_remark')
                    : ($status === PayrollConstants::ATTENDANCE_WEEKLY_OFF ? \App\Support\WeeklyOff::label(Carbon::parse($date)) : 'Holiday calendar'),
            ]);
        }

        // Days after today: absent where needed, absent no longer needed is taken off.
        foreach ($futureDates as $date) {
            if (in_array($date, $absentOn, true)) {
                AttendanceEntry::updateOrCreate(['employee_id' => $employee->id, 'attendance_date' => $date], [
                    'status' => PayrollConstants::ATTENDANCE_ABSENT, 'leave_type_id' => null, 'leave_day_part' => null,
                    'remarks' => __('messages.attendance.quick_remark'),
                ]);
            } else {
                AttendanceEntry::where('employee_id', $employee->id)->whereDate('attendance_date', $date)
                    ->where('status', PayrollConstants::ATTENDANCE_ABSENT)->get()->each->delete();
            }
        }

        // Current marks, grouped the way the quick page counts them (unpaid leave = absent).
        $existing = AttendanceEntry::where('employee_id', $employee->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status', [PayrollConstants::ATTENDANCE_PRESENT, PayrollConstants::ATTENDANCE_ABSENT, PayrollConstants::ATTENDANCE_LEAVE])
            ->whereNotIn('attendance_date', $extraDates)
            ->orderBy('attendance_date')
            ->get()
            ->groupBy(function (AttendanceEntry $entry) use ($leaveIds) {
                if ((int) $entry->status === PayrollConstants::ATTENDANCE_PRESENT) {
                    return 'P';
                }
                if ((int) $entry->status === PayrollConstants::ATTENDANCE_LEAVE && in_array((int) $entry->leave_type_id, $leaveIds, true)) {
                    // Half-leave days are their own group (half leave + half present).
                    $half = in_array($entry->leave_day_part, ['first_half', 'second_half'], true);

                    return ($half ? 'H' : 'L') . (int) $entry->leave_type_id;
                }

                // Half-absent days too (half absent + half present).
                return in_array($entry->leave_day_part, ['first_half', 'second_half'], true) ? 'AH' : 'A';
            });

        // Types that went down give back their latest days.
        $released = collect();
        foreach ($existing as $key => $entries) {
            $surplus = $entries->count() - ($targets[$key] ?? 0);
            if ($surplus > 0) {
                $released = $released->merge($entries->sortByDesc('attendance_date')->take($surplus));
            }
        }

        $marked = $existing->flatten()->map(function (AttendanceEntry $entry) {
            return Carbon::parse($entry->attendance_date)->toDateString();
        })->all();
        $releasedByDate = $released->keyBy(function (AttendanceEntry $entry) {
            return Carbon::parse($entry->attendance_date)->toDateString();
        });
        // Free days: blank working days first (in date order), then the given-back days.
        $pool = array_merge(
            array_values(array_diff($days['working_dates'], $marked)),
            $releasedByDate->keys()->filter(function ($date) use ($days) {
                return in_array($date, $days['working_dates'], true);
            })->sort()->values()->all()
        );

        $remark = __('messages.attendance.quick_remark');
        foreach ($targets as $key => $target) {
            $missing = $target - min($target, optional($existing->get($key))->count() ?? 0);
            for ($i = 0; $i < $missing && $pool; $i++) {
                $date = array_shift($pool);
                $releasedByDate->forget($date);
                $typeId = in_array($key[0], ['L', 'H'], true) ? (int) substr($key, 1) : null;
                AttendanceEntry::updateOrCreate(['employee_id' => $employee->id, 'attendance_date' => $date], [
                    'status' => $key === 'P' ? PayrollConstants::ATTENDANCE_PRESENT : ($typeId ? PayrollConstants::ATTENDANCE_LEAVE : PayrollConstants::ATTENDANCE_ABSENT),
                    'leave_type_id' => $typeId,
                    'leave_day_part' => $typeId ? ($key[0] === 'H' ? 'first_half' : 'full') : ($key === 'AH' ? 'first_half' : null),
                    'remarks' => $remark,
                ]);
            }
        }

        // Given-back days nobody needed become "not marked" again.
        $releasedByDate->each(function (AttendanceEntry $entry) {
            $entry->delete();
        });
    }
    /**
     * Working dates (not Sunday / holiday) from joining up to today within the month, Sundays /
     * holidays up to today, the dates after today, plus the numbers used to show payable days the way payroll counts them.
     */
    private function employeeDays(Employee $employee, Carbon $start, Carbon $end, array $holidays): array
    {
        // Only this employee's holidays: the ones for everyone and their category's.
        $holidays = $this->attendance->activeHolidayDates($start, $end, $employee);
        $joining = $employee->joining_date ? $employee->joining_date->copy()->startOfDay() : $start->copy();
        $from = $joining->gt($start) ? $joining : $start->copy();
        $until = $end->copy()->min(Carbon::today());
        $calendarBasis = config('payroll.payroll_rules.salary_day_basis', 'working') === 'calendar';
        $working = [];
        $offs = [];
        $future = [];
        $monthWorking = 0;
        $preJoining = 0;

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $key = $date->toDateString();
            $weeklyOff = \App\Support\WeeklyOff::isOff($employee, $date);
            $isOff = $weeklyOff || in_array($key, $holidays, true);
            if (! $isOff) {
                $monthWorking++;
            }
            if ($date->lt($from)) {
                $preJoining += ($calendarBasis || ! $isOff) ? 1 : 0;
                continue;
            }
            if ($date->gt($until)) {
                $future[] = $key;
                continue;
            }
            if ($isOff) {
                $offs[$key] = $weeklyOff ? PayrollConstants::ATTENDANCE_WEEKLY_OFF : PayrollConstants::ATTENDANCE_HOLIDAY;
            } else {
                $working[] = $key;
            }
        }

        return [
            'from' => $from,
            'working_dates' => $working,
            'off_dates' => $offs,
            'future_dates' => $future,
            'salary_days' => $calendarBasis ? $start->daysInMonth : $monthWorking,
            'pre_joining' => $preJoining,
        ];
    }

    private function employees(Carbon $end): Collection
    {
        return Employee::with(['department', 'category'])
            ->whereIn('status', PayrollConstants::workingEmployeeStatuses())
            ->whereDate('joining_date', '<=', $end->toDateString())
            ->orderBySerial()
            ->get();
    }

    /**
     * employee id => paid leave type id => days that can be booked in this month
     * (yearly entitlement - used in other months). Used here and on the monthly attendance sheet.
     */
    public function monthLeaveBalances(Collection $employees, string $monthValue): array
    {
        [$start, $end] = $this->monthRange($monthValue);
        $usedOutside = $this->leaveUsedOutsideMonth($employees->pluck('id')->all(), $start, $end);
        $types = $this->paidLeaveTypes();

        return $employees->mapWithKeys(function (Employee $employee) use ($types, $start, $usedOutside) {
            return [$employee->id => $types->mapWithKeys(function (LeaveType $type) use ($employee, $start, $usedOutside) {
                $used = $usedOutside[$employee->id][$type->id] ?? 0;

                return [$type->id => max(0, round($this->attendance->paidLeaveEntitlement($employee, $type, $start->year) - $used, 2))];
            })->all()];
        })->all();
    }

    /**
     * EL above its balance is taken from what is left of the other leave (CL, then ML).
     * What none of them can cover stays on EL, and the balance check refuses it.
     */
    private function moveExtraEarnedLeave(array $leave, Collection $types, array $balance): array
    {
        $earned = $types->first(function (LeaveType $type) {
            return strtoupper((string) $type->code) === LeaveType::EARNED;
        });
        if (! $earned) {
            return $leave;
        }
        $over = $leave[$earned->id] - floor($balance[$earned->id] * 2) / 2;
        foreach ($types as $type) {
            if ($over <= 0) {
                break;
            }
            if (! in_array(strtoupper((string) $type->code), LeaveType::COVERS_EARNED, true)) {
                continue;
            }
            $take = min($over, max(0, floor(($balance[$type->id] - $leave[$type->id]) * 2) / 2));
            $leave[$type->id] += $take;
            $leave[$earned->id] -= $take;
            $over -= $take;
        }

        return $leave;
    }

    private function paidLeaveTypes(): Collection
    {
        return $this->attendance->orderedLeaveTypes()->filter(function (LeaveType $type) {
            return $type->is_paid && strtoupper((string) $type->code) !== LeaveType::LOSS_OF_PAY;
        })->values();
    }

    /** employee id => present / absent / leave per type already marked in the month. */
    private function monthCounts(array $employeeIds, Carbon $start, Carbon $end): array
    {
        $counts = [];
        AttendanceEntry::whereIn('employee_id', $employeeIds)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status', [PayrollConstants::ATTENDANCE_PRESENT, PayrollConstants::ATTENDANCE_ABSENT, PayrollConstants::ATTENDANCE_LEAVE])
            ->selectRaw("employee_id, status, leave_type_id, SUM(CASE WHEN status IN (?, ?) AND leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) AS total, SUM(CASE WHEN status IN (?, ?) AND leave_day_part IN ('first_half', 'second_half') THEN 1 ELSE 0 END) AS halves", [PayrollConstants::ATTENDANCE_LEAVE, PayrollConstants::ATTENDANCE_ABSENT, PayrollConstants::ATTENDANCE_LEAVE, PayrollConstants::ATTENDANCE_ABSENT])
            ->groupBy('employee_id', 'status', 'leave_type_id')
            ->get()
            ->each(function ($entry) use (&$counts) {
                $row = &$counts[$entry->employee_id];
                $row = $row ?: ['present' => 0, 'absent' => 0, 'leave' => []];
                if ((int) $entry->status === PayrollConstants::ATTENDANCE_PRESENT) {
                    $row['present'] += (float) $entry->total;
                } elseif ((int) $entry->status === PayrollConstants::ATTENDANCE_ABSENT) {
                    $row['absent'] += (float) $entry->total;
                    // The other half of a half-absent day is worked.
                    $row['present'] += 0.5 * (int) $entry->halves;
                } else {
                    $row['leave'][(int) $entry->leave_type_id] = ($row['leave'][(int) $entry->leave_type_id] ?? 0) + (float) $entry->total;
                    // The other half of a half-leave day is worked.
                    $row['present'] += 0.5 * (int) $entry->halves;
                }
            });

        return $counts;
    }

    /** employee id => leave type id => days booked in the same year but outside this month. */
    private function leaveUsedOutsideMonth(array $employeeIds, Carbon $start, Carbon $end): array
    {
        $used = [];
        AttendanceEntry::whereIn('employee_id', $employeeIds)
            ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
            ->whereNotNull('leave_type_id')
            ->whereYear('attendance_date', $start->year)
            ->where(function ($query) use ($start, $end) {
                $query->whereDate('attendance_date', '<', $start->toDateString())
                    ->orWhereDate('attendance_date', '>', $end->toDateString());
            })
            ->selectRaw("employee_id, leave_type_id, SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) AS total")
            ->groupBy('employee_id', 'leave_type_id')
            ->get()
            ->each(function ($entry) use (&$used) {
                $used[$entry->employee_id][$entry->leave_type_id] = (float) $entry->total;
            });

        return $used;
    }

    private function transferredEmployeeIds(string $monthValue): array
    {
        // An untransferred salary is kept as paid: locked here like a transferred one.
        return PayrollEmployee::where(function ($query) {
            $query->where('status', PayrollConstants::PAYROLL_PAID)->orWhereNotNull('untransferred_at');
        })
            ->whereHas('run.period', function ($query) use ($monthValue) {
                $query->where('period_key', $monthValue);
            })
            ->pluck('employee_id')
            ->map(function ($id) {
                return (int) $id;
            })
            ->all();
    }

    private function monthRange(string $monthValue): array
    {
        $start = Carbon::createFromFormat('Y-m', $monthValue)->startOfMonth()->startOfDay();

        return [$start, $start->copy()->endOfMonth()->startOfDay()];
    }

    /**
     * Days as typed, to the nearest half day.
     *
     * @param  float|int|string|null  $value
     */
    private function days($value): float
    {
        return max(0, round((float) $value * 2) / 2);
    }
}
