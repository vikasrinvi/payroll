<?php

namespace App\Reports\Datasets;

use App\Models\Employee;
use App\Reports\ReportDataset;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Month-wise attendance count per employee (one grouped query, no per-day loading). */
class AttendanceSummaryDataset extends ReportDataset
{
    public function key(): string
    {
        return 'attendance_summary';
    }

    public function label(): string
    {
        return 'Attendance Summary';
    }

    public function description(): string
    {
        return 'Working days, present, absent, leave, half days, holidays and unmarked days per employee per month, with attendance %.';
    }

    public function icon(): string
    {
        return 'ti ti-calendar-stats';
    }

    public function category(): string
    {
        return 'Attendance & Leave';
    }

    public function period(): ?string
    {
        return 'month_range';
    }

    public function defaultEmployeeStatus(): string
    {
        return 'working';
    }

    public function defaultSort(): array
    {
        return ['month', 'asc'];
    }

    public function columns(): array
    {
        return ['month' => self::col('Month', 'month', true, 'Attendance')]
            + $this->employeeColumns()
            + [
                'working_days' => self::col('Working Days', 'days', true, 'Attendance'),
                'present' => self::col('Present', 'days', true, 'Attendance'),
                'absent' => self::col('Absent', 'days', true, 'Attendance'),
                'leave' => self::col('Leave', 'days', true, 'Attendance'),
                'half_days' => self::col('Half-day Leaves', 'days', false, 'Attendance'),
                'weekly_off' => self::col('Weekly Off', 'days', false, 'Attendance'),
                'holidays' => self::col('Holidays', 'days', false, 'Attendance'),
                'not_marked' => self::col('Not Marked', 'days', true, 'Attendance'),
                'attendance_percent' => self::col('Attendance %', 'percent', true, 'Attendance'),
            ];
    }

    public function rows(array $params): Collection
    {
        $from = $this->monthStart($params['month_from']);
        $to = $this->monthStart($params['month_to'])->endOfMonth();
        $lastDay = $to->copy()->min(Carbon::today());
        if ($lastDay->lt($from)) {
            return collect();
        }

        $ids = $this->employeeIds($params);
        $employees = Employee::with(['department', 'category'])
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIntegerInRaw('id', $ids ?: [0]);
            })
            ->whereDate('joining_date', '<=', $lastDay->toDateString())
            ->get()
            ->keyBy('id');

        // employee_id|Y-m|status -> days (half-day leave / absent counts 0.5)
        $counts = DB::table('attendance_entries')
            ->whereNull('deleted_at')
            ->whereIntegerInRaw('employee_id', $employees->keys()->all() ?: [0])
            ->whereBetween('attendance_date', [$from->toDateString(), $lastDay->toDateString()])
            ->selectRaw("employee_id, DATE_FORMAT(attendance_date, '%Y-%m') as ym, status,
                SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) as days,
                SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 1 ELSE 0 END) as halves,
                COUNT(*) as entries")
            ->groupBy('employee_id', 'ym', 'status')
            ->get()
            ->groupBy(function ($row) {
                return $row->employee_id . '|' . $row->ym;
            });

        // Per month, running counts of working / off / holiday days up to each day,
        // so each employee-month is a subtraction instead of a day-by-day loop.
        // One calendar per weekly-off pattern (most use Sunday; a few have their own off day) and
        // Employee Category (a holiday may be for one category only).
        $calendars = [];
        $calendarFor = function (array $weeklyOff, ?int $categoryId) use (&$calendars, $from, $lastDay) {
            $key = implode(',', $weeklyOff) . '|' . $categoryId;
            if (isset($calendars[$key])) {
                return $calendars[$key];
            }
            $holidays = \App\Support\HolidayCalendar::forCategory($categoryId, $from, $lastDay);
            $calendar = [];
            for ($month = $from->copy(); $month->lte($lastDay); $month->addMonth()) {
                $running = [[0, 0, 0]];
                $last = $month->copy()->endOfMonth()->min($lastDay)->day;
                for ($day = 1; $day <= $last; $day++) {
                    $date = $month->copy()->day($day);
                    [$working, $offs, $holidayDays] = $running[$day - 1];
                    if (in_array((int) $date->dayOfWeek, $weeklyOff, true)) {
                        $offs++;
                    } elseif ($holidays->has($date->toDateString())) {
                        $holidayDays++;
                    } else {
                        $working++;
                    }
                    $running[$day] = [$working, $offs, $holidayDays];
                }
                $calendar[$month->format('Y-m')] = ['counts' => $running, 'last' => $last];
            }

            return $calendars[$key] = $calendar;
        };

        $rows = collect();
        foreach ($employees as $employee) {
            $calendar = $calendarFor(\App\Support\WeeklyOff::daysFor($employee), $employee->employee_category_id ? (int) $employee->employee_category_id : null);
            $joined = $employee->joining_date->format('Y-m');
            foreach ($calendar as $ym => $info) {
                if ($ym < $joined) {
                    continue;
                }
                $firstDay = $ym === $joined ? (int) $employee->joining_date->day : 1;
                if ($firstDay > $info['last']) {
                    continue;
                }
                $endCounts = $info['counts'][$info['last']];
                $beforeCounts = $info['counts'][$firstDay - 1];
                $working = $endCounts[0] - $beforeCounts[0];
                $offs = $endCounts[1] - $beforeCounts[1];
                $holidayCount = $endCounts[2] - $beforeCounts[2];
                $month = Carbon::createFromFormat('Y-m-d', $ym . '-01');

                $byStatus = $counts->get($employee->id . '|' . $month->format('Y-m'), collect())->keyBy('status');
                $present = (float) optional($byStatus->get(PayrollConstants::ATTENDANCE_PRESENT))->days;
                $absentRow = $byStatus->get(PayrollConstants::ATTENDANCE_ABSENT);
                $absent = (float) optional($absentRow)->days;
                $leaveRow = $byStatus->get(PayrollConstants::ATTENDANCE_LEAVE);
                $leave = (float) optional($leaveRow)->days;
                $halfDays = (int) optional($leaveRow)->halves;
                // A half-day leave / absent is also half a day present.
                $present += ($halfDays + (int) optional($absentRow)->halves) * 0.5;
                $marked = (int) optional($byStatus->get(PayrollConstants::ATTENDANCE_PRESENT))->entries
                    + (int) optional($byStatus->get(PayrollConstants::ATTENDANCE_ABSENT))->entries
                    + (int) optional($leaveRow)->entries;

                $rows->push($this->employeeValues($employee) + [
                    'month' => $month->format('Y-m'),
                    'working_days' => $working,
                    'present' => $present,
                    'absent' => $absent,
                    'leave' => $leave,
                    'half_days' => $halfDays,
                    'weekly_off' => $offs,
                    'holidays' => $holidayCount,
                    'not_marked' => max(0, $working - $marked),
                    'attendance_percent' => $working > 0 ? round(($present + $leave) / $working * 100, 1) : null,
                ]);
            }
        }

        return $rows;
    }
}
