<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Repositories\AttendanceRepository;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PayrollPolicyService
{
    private AttendanceRepository $attendance;

    public function __construct(AttendanceRepository $attendance)
    {
        $this->attendance = $attendance;
    }

    public function monthSummary(Employee $employee, Carbon $start, Carbon $end): array
    {
        $holidayMap = $this->attendance->activeHolidayMap($start, $end, $employee);
        $holidayDates = $holidayMap->keys()->all();
        // The employee's own weekly off (e.g. Monday), else the company's (Sunday).
        $weeklyOffDays = \App\Support\WeeklyOff::daysFor($employee);
        $calendarDays = $start->diffInDays($end) + 1;
        $weeklyOffCount = 0;
        $holidayCount = 0;
        $preJoiningUnpaidDays = 0.0;
        $preJoiningWeeklyOffDays = 0.0;
        $preJoiningHolidayDays = 0.0;
        $joiningDate = $employee->joining_date ? $employee->joining_date->copy()->startOfDay() : null;
        $salaryStart = $joiningDate && $joiningDate->gt($start) ? $joiningDate->copy() : $start->copy();
        // Last day with salary: the last working day of an employee who left this month, else the month end.
        $salaryEnd = $this->salaryEnd($employee, $end);

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if (in_array((int) $date->dayOfWeek, $weeklyOffDays, true)) {
                $weeklyOffCount++;
                continue;
            }

            if (in_array($date->toDateString(), $holidayDates, true)) {
                $holidayCount++;
            }
        }

        // Days not employed (before joining / after leaving) are counted together: never earned.
        if ($salaryStart->gt($start) || $salaryEnd->lt($end)) {
            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                if ($date->gte($salaryStart) && $date->lte($salaryEnd)) {
                    continue;
                }
                if (in_array((int) $date->dayOfWeek, $weeklyOffDays, true)) {
                    $preJoiningWeeklyOffDays++;
                    continue;
                }

                if (in_array($date->toDateString(), $holidayDates, true)) {
                    $preJoiningHolidayDays++;
                    continue;
                }

                $preJoiningUnpaidDays++;
            }
        }

        $workingDays = max(1, $calendarDays - $weeklyOffCount - $holidayCount);

        // Calendar basis: every day of the month is a salary day, so days before joining
        // (including Sundays/holidays) are unpaid and offs after joining are paid.
        $calendarBasis = config('payroll.payroll_rules.salary_day_basis', 'working') === 'calendar';
        if ($calendarBasis) {
            $preJoiningUnpaidDays += $preJoiningWeeklyOffDays + $preJoiningHolidayDays;
        }
        $salaryDays = $calendarBasis ? $calendarDays : $workingDays;
        $attendance = $salaryStart->lte($salaryEnd)
            ? $this->attendance->attendanceForEmployeePeriod($employee, $salaryStart, $salaryEnd)
            : collect();
        // A half-absent day cuts half a day.
        $absentDays = (float) $attendance->where('status', PayrollConstants::ATTENDANCE_ABSENT)->sum(function ($entry) {
            return in_array($entry->leave_day_part, ['first_half', 'second_half'], true) ? 0.5 : 1;
        });
        $leaveBreakup = $this->attendanceLeaveBreakup($employee, $attendance->where('status', PayrollConstants::ATTENDANCE_LEAVE), $start);
        $halfDays = $leaveBreakup['half_leave_days'];
        $unpaidDays = $preJoiningUnpaidDays + $absentDays + $leaveBreakup['unpaid_leave_days'];

        return [
            'calendar_days' => $calendarDays,
            'weekly_off_days' => $weeklyOffCount,
            'holiday_days' => $holidayCount,
            'working_days' => $workingDays,
            'salary_start_date' => $salaryStart->toDateString(),
            'pre_joining_unpaid_days' => $preJoiningUnpaidDays,
            'pre_joining_weekly_off_days' => $preJoiningWeeklyOffDays,
            'pre_joining_holiday_days' => $preJoiningHolidayDays,
            'paid_leave_days' => $leaveBreakup['paid_leave_days'],
            'unpaid_leave_days' => $leaveBreakup['unpaid_leave_days'],
            'absent_days' => $absentDays,
            'half_days' => $halfDays,
            'unpaid_attendance_days' => $leaveBreakup['unpaid_leave_days'],
            'unpaid_days' => $unpaidDays,
            'salary_days' => $salaryDays,
            'day_basis' => $calendarBasis ? 'calendar' : 'working',
            'payable_days' => max(0, $salaryDays - $unpaidDays),
            'daily_attendance' => $this->dailyAttendance($employee, $start, $end, $holidayDates, $weeklyOffDays),
        ];
    }

    public function dailyAttendance(Employee $employee, Carbon $start, Carbon $end, ?array $holidayDates = null, ?array $weeklyOffDays = null, bool $includeFuture = false): array
    {
        $today = Carbon::today();
        $visibleEnd = $includeFuture ? $end->copy() : $end->copy()->min($today);
        $holidayMap = $this->attendance->activeHolidayMap($start, $end, $employee);
        $holidayDates = $holidayDates ?: $holidayMap->keys()->all();
        $weeklyOffDays = $weeklyOffDays ?: \App\Support\WeeklyOff::daysFor($employee);
        $joiningDate = $employee->joining_date ? $employee->joining_date->copy()->startOfDay() : null;
        $attendanceStart = $joiningDate && $joiningDate->gt($start) ? $joiningDate->copy() : $start->copy();
        $salaryEnd = $this->salaryEnd($employee, $end);
        $attendance = $attendanceStart->lte($visibleEnd)
            ? $this->attendance->attendanceForEmployeePeriod($employee, $attendanceStart, $visibleEnd)
            ->keyBy(function ($entry) {
                return Carbon::parse($entry->attendance_date)->toDateString();
            })
            : collect();
        $leaves = $attendanceStart->lte($visibleEnd)
            ? $this->attendance->approvedLeavesForEmployeePeriod($employee, $attendanceStart, $visibleEnd)
            : collect();
        $days = [];

        for ($date = $start->copy(); $date->lte($visibleEnd); $date->addDay()) {
            $dateKey = $date->toDateString();
            $entry = $attendance->get($dateKey);
            $leave = $leaves->first(function ($leaveRequest) use ($dateKey) {
                return Carbon::parse($leaveRequest->start_date)->lte($dateKey)
                    && Carbon::parse($leaveRequest->end_date)->gte($dateKey);
            });

            // Screen key (string) for views; the database value stays a number.
            $status = PayrollConstants::ATTENDANCE_KEY_NOT_MARKED;
            $label = 'Not Marked';

            if ($joiningDate && $date->lt($joiningDate)) {
                $status = PayrollConstants::ATTENDANCE_KEY_NOT_JOINED;
                $label = 'Before joining';
            } elseif ($date->gt($salaryEnd)) {
                $status = PayrollConstants::ATTENDANCE_KEY_NOT_JOINED;
                $label = 'After leaving';
            } elseif (in_array((int) $date->dayOfWeek, $weeklyOffDays, true)) {
                $status = PayrollConstants::attendanceKey(PayrollConstants::ATTENDANCE_WEEKLY_OFF);
                $label = \App\Support\WeeklyOff::label($date);
            } elseif (in_array($dateKey, $holidayDates, true)) {
                $status = PayrollConstants::attendanceKey(PayrollConstants::ATTENDANCE_HOLIDAY);
                $label = $holidayMap->get($dateKey, 'Holiday');
            } elseif ($date->gt($today)) {
                $status = PayrollConstants::ATTENDANCE_KEY_FUTURE;
                $label = 'Upcoming';
            } elseif ($entry) {
                $status = PayrollConstants::attendanceKey($entry->status) ?: PayrollConstants::ATTENDANCE_KEY_NOT_MARKED;
                $label = PayrollConstants::attendanceStatusLabel($entry->status);
                if ((int) $entry->status === PayrollConstants::ATTENDANCE_LEAVE) {
                    $label = optional($entry->leaveType)->name ?: 'Leave';
                    if ($entry->leave_day_part === 'first_half') {
                        $label .= ' - 1st Half';
                    } elseif ($entry->leave_day_part === 'second_half') {
                        $label .= ' - 2nd Half';
                    }
                } elseif ((int) $entry->status === PayrollConstants::ATTENDANCE_ABSENT && in_array($entry->leave_day_part, ['first_half', 'second_half'], true)) {
                    $label .= ' - Half Day';
                }
            } elseif ($leave) {
                $status = PayrollConstants::attendanceKey(PayrollConstants::ATTENDANCE_LEAVE);
                $label = optional($leave->leaveType)->name ?: 'Leave';
            }

            $days[] = [
                'date' => $dateKey,
                'day' => $date->format('D'),
                'status' => $status,
                'label' => $label,
                'short' => $this->shortAttendanceCode($status),
                'in_time' => optional($entry)->in_time,
                'out_time' => optional($entry)->out_time,
            ];
        }

        return $days;
    }

    /** The last working day when the employee left within the period, else the period end. */
    private function salaryEnd(Employee $employee, Carbon $end): Carbon
    {
        $left = $employee->status === PayrollConstants::EMPLOYEE_SEPARATED && $employee->separation_date
            ? $employee->separation_date->copy()->startOfDay() : null;

        return $left && $left->lt($end) ? $left : $end->copy();
    }

    private function shortAttendanceCode(string $status): string
    {
        return [
            'present' => 'P',
            'absent' => 'A',
            'leave' => 'L',
            'weekly_off' => 'WO',
            'holiday' => 'HD',
            PayrollConstants::ATTENDANCE_KEY_NOT_JOINED => 'NJ',
            PayrollConstants::ATTENDANCE_KEY_NOT_MARKED => '-',
            PayrollConstants::ATTENDANCE_KEY_FUTURE => '',
        ][$status] ?? '-';
    }

    private function attendanceLeaveBreakup(Employee $employee, Collection $leaves, Carbon $start): array
    {
        $paidDays = 0.0;
        $unpaidDays = 0.0;
        $halfLeaveDays = 0.0;
        $usedByType = [];

        foreach ($leaves->sortBy('attendance_date') as $leave) {
            $days = in_array($leave->leave_day_part, ['first_half', 'second_half'], true) ? 0.5 : 1.0;
            $halfLeaveDays += $days < 1 ? $days : 0.0;

            if (! $leave->leaveType) {
                $allocated = $this->allocateAutoLeave($employee, $start, $days, $usedByType);
                $paidDays += $allocated['paid'];
                $unpaidDays += $allocated['unpaid'];
                continue;
            }

            if (! $leave->leaveType->is_paid) {
                $unpaidDays += $days;
                continue;
            }

            $typeId = $leave->leaveType->id;
            $usedBefore = $this->attendance->approvedPaidLeavesUsedBefore($employee, $leave->leaveType, $start);
            $usedByType[$typeId] = $usedByType[$typeId] ?? 0.0;
            $quota = $this->attendance->paidLeaveEntitlement($employee, $leave->leaveType, $start->year);
            $remaining = max(0, $quota - $usedBefore - $usedByType[$typeId]);
            $paidPart = min($days, $remaining);
            $paidDays += $paidPart;
            $usedByType[$typeId] += $paidPart;
            $unpaidDays += max(0, $days - $paidPart);
        }

        return [
            'paid_leave_days' => $paidDays,
            'unpaid_leave_days' => $unpaidDays,
            'half_leave_days' => $halfLeaveDays,
        ];
    }

    private function allocateAutoLeave(Employee $employee, Carbon $start, float $days, array &$usedByType): array
    {
        $remainingDays = $days;
        $paid = 0.0;
        $types = LeaveType::where('status', PayrollConstants::STATUS_ACTIVE)
            ->where('is_paid', true)
            ->whereIn('code', config('payroll.payroll_rules.attendance_leave_priority', ['CO', 'EL', 'CL', 'ML']))
            ->get()
            ->sortBy(function (LeaveType $type) {
                return array_search($type->code, config('payroll.payroll_rules.attendance_leave_priority', ['CO', 'EL', 'CL', 'ML']), true);
            });

        foreach ($types as $type) {
            if ($remainingDays <= 0) {
                break;
            }

            $usedBefore = $this->attendance->approvedPaidLeavesUsedBefore($employee, $type, $start);
            $usedByType[$type->id] = $usedByType[$type->id] ?? 0.0;
            $quota = $this->attendance->paidLeaveEntitlement($employee, $type, $start->year);
            $available = max(0, $quota - $usedBefore - $usedByType[$type->id]);
            $take = min($remainingDays, $available);
            $paid += $take;
            $usedByType[$type->id] += $take;
            $remainingDays -= $take;
        }

        return [
            'paid' => $paid,
            'unpaid' => max(0, $remainingDays),
        ];
    }
}
