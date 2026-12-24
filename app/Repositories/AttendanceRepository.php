<?php

namespace App\Repositories;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Support\AttendanceLock;
use App\Support\PayrollConstants;
use App\Support\TableCache;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceRepository
{
    private OrganizationRepository $organization;

    /** employee:year => [leave type id => extra days] for this request */
    private array $extraLeaveMemo = [];

    /** employee:type:year => carried-forward days, and employee:type => [year => used days] */
    private array $carryMemo = [];

    private array $usedByYearMemo = [];

    private ?int $carryStartYear = null;

    public function __construct(OrganizationRepository $organization)
    {
        $this->organization = $organization;
    }

    public function leaveTypesForSheet(): Collection
    {
        return LeaveType::latest()->get();
    }

    public function leaveRequestsForEmployee(Employee $employee): Collection
    {
        return LeaveRequest::with('leaveType')
            ->where('employee_id', $employee->id)
            ->latest('start_date')
            ->get();
    }

    public function employeesForSelect(): array
    {
        return Employee::whereIn('status', PayrollConstants::workingEmployeeStatuses())
            ->orderBySerial()
            ->get()
            ->mapWithKeys(function (Employee $employee) {
                return [$employee->id => $employee->employee_code . ' - ' . $employee->name];
            })
            ->toArray();
    }

    public function monthlySheetData(string $selectedMonth): array
    {
        $month = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth();
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $days = collect();

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $days->push($date->copy());
        }

        $employees = Employee::with(['department', 'category'])
            ->whereIn('status', PayrollConstants::workingEmployeeStatuses())
            ->whereDate('joining_date', '<=', $end->toDateString())
            ->orderBySerial()
            ->get();

        $attendanceMap = AttendanceEntry::whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->keyBy(function (AttendanceEntry $entry) {
                return $entry->employee_id . '_' . Carbon::parse($entry->attendance_date)->toDateString();
            });

        return [
            'attendanceMap' => $attendanceMap,
            // Header: a holiday of any category; each employee's row: only their own (HolidayCalendar).
            'holidayMap' => \App\Support\HolidayCalendar::anyCategory($start, $end),
            // employee id => date => holiday name: each employee's own holidays (everyone's and their category's).
            'employeeHolidays' => $employees->mapWithKeys(function (Employee $employee) use ($start, $end) {
                return [$employee->id => \App\Support\HolidayCalendar::forEmployee($employee, $start, $end)];
            }),
            'leaveMap' => $this->leaveMap($this->visibleLeavesForPeriod($start, $end)),
            'sheetEmployees' => $employees,
            'monthDays' => $days,
            'selectedMonth' => $selectedMonth,
            'employees' => $this->employeesForSelect(),
            'leaveTypes' => $this->orderedLeaveTypes(),
            'lockedEmployeeIds' => app(AttendanceLock::class)->lockedEmployeeIds($selectedMonth),
            'transferredEmployeeIds' => app(AttendanceLock::class)->transferredEmployeeIds($selectedMonth),
            // Leave that can still be booked this month, per paid type: a type with none left can't be picked.
            'leaveBalances' => app(QuickAttendanceRepository::class)->monthLeaveBalances($employees, $selectedMonth),
        ];
    }

    /**
     * For the Revert Attendance button: per Employee Category (App\Support\CategoryFilter::key), how many employees
     * have marked days that can go back ('revert') and how many have their salary transferred ('transferred').
     */
    public function revertSummary(string $monthValue): array
    {
        $summary = [];
        foreach ($this->revertableEntries($monthValue)->groupBy('employee_id') as $employeeId => $entries) {
            if (! $entries->contains(function (AttendanceEntry $entry) {
                return in_array((int) $entry->status, [PayrollConstants::ATTENDANCE_PRESENT, PayrollConstants::ATTENDANCE_ABSENT, PayrollConstants::ATTENDANCE_LEAVE], true);
            })) {
                continue; // only Sundays / holidays filled in by themselves: nothing to take back
            }
            $key = \App\Support\CategoryFilter::key($entries->first()->employee);
            $summary[$key]['revert'] = ($summary[$key]['revert'] ?? 0) + 1;
        }
        $transferred = app(AttendanceLock::class)->transferredEmployeeIds($monthValue);
        foreach (Employee::with('category')->whereIn('id', $transferred)->get() as $employee) {
            $key = \App\Support\CategoryFilter::key($employee);
            $summary[$key]['transferred'] = ($summary[$key]['transferred'] ?? 0) + 1;
        }

        return array_map(function ($row) {
            return $row + ['revert' => 0, 'transferred' => 0];
        }, $summary);
    }

    /**
     * Takes the month's attendance back to not marked (the days stay in the database as deleted, as any removed
     * mark). Never where the salary is transferred; days of an approved leave request stay, with that request.
     *
     * @param  array  $categories  App\Support\CategoryFilter keys; none = every category
     * @return int employees changed
     */
    public function revertMonth(string $monthValue, array $categories = []): int
    {
        $marked = [PayrollConstants::ATTENDANCE_PRESENT, PayrollConstants::ATTENDANCE_ABSENT, PayrollConstants::ATTENDANCE_LEAVE];
        $changed = [];
        DB::transaction(function () use ($monthValue, $categories, $marked, &$changed) {
            foreach ($this->revertableEntries($monthValue) as $entry) {
                if ($categories && ! in_array(\App\Support\CategoryFilter::key($entry->employee), $categories, true)) {
                    continue;
                }
                if (in_array((int) $entry->status, $marked, true)) {
                    $changed[$entry->employee_id] = true;
                }
                $entry->delete();
            }
        });

        return count($changed);
    }

    /** The month's marks that Revert may take back. */
    private function revertableEntries(string $monthValue): Collection
    {
        $month = Carbon::createFromFormat('Y-m', $monthValue)->startOfMonth();
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $approved = $this->leaveMap($this->visibleLeavesForPeriod($start, $end)->where('status', PayrollConstants::LEAVE_APPROVED));

        return AttendanceEntry::with('employee.category')
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->whereNotIn('employee_id', app(AttendanceLock::class)->transferredEmployeeIds($monthValue))
            ->get()
            ->filter(function (AttendanceEntry $entry) use ($approved) {
                return $entry->employee && ! ((int) $entry->status === PayrollConstants::ATTENDANCE_LEAVE
                    && $approved->has($entry->employee_id . '_' . Carbon::parse($entry->attendance_date)->toDateString()));
            })
            ->values();
    }

    /** Saves the sheet; returns how many employees were left as they were because their salary is transferred. */
    public function saveMonthlySheet(string $monthValue, array $statuses, array $leaveTypes, array $leaveParts): int
    {
        $month = Carbon::createFromFormat('Y-m', $monthValue)->startOfMonth();
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $today = Carbon::today();
        // Only the rows the sheet sent (its changed rows); the others stay as they are.
        $employees = Employee::whereIn('status', PayrollConstants::workingEmployeeStatuses())
            ->whereIn('id', array_map('intval', array_keys($statuses)))
            ->get()->keyBy('id');
        $leaveMap = $this->leaveMap($this->visibleLeavesForPeriod($start, $end));
        $locked = array_flip(app(AttendanceLock::class)->lockedEmployeeIds($monthValue));
        // The month's marks of these employees, read once: unchanged days are not written again.
        $existing = AttendanceEntry::whereIn('employee_id', $employees->keys())
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->get(['id', 'employee_id', 'attendance_date', 'status', 'leave_type_id', 'leave_day_part'])
            ->keyBy(function (AttendanceEntry $entry) {
                return $entry->employee_id . '_' . Carbon::parse($entry->attendance_date)->toDateString();
            });
        $skipped = 0;
        $now = now();
        $inserts = [];
        $updates = []; // the new values (JSON) => entry ids
        $changed = [];

        foreach ($employees as $employee) {
            if (isset($locked[$employee->id])) {
                $skipped++;
                continue;
            }
            $taken = [];
            $holidayDates = $this->activeHolidayDates($start, $end, $employee);
            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                if ($date->gt($today) || ($employee->joining_date && $date->lt($employee->joining_date->copy()->startOfDay()))) {
                    continue;
                }

                $dateKey = $date->toDateString();
                $leaveRequest = $leaveMap->get($employee->id . '_' . $dateKey);
                $status = $this->monthlySheetStatus(
                    $employee,
                    $date,
                    $dateKey,
                    $statuses[$employee->id][$dateKey] ?? null,
                    $leaveRequest,
                    $holidayDates
                );

                // Left blank on the sheet: keep it unmarked instead of guessing "absent".
                if ($status === null) {
                    continue;
                }
                $leaveTypeId = $status === PayrollConstants::ATTENDANCE_LEAVE
                    ? ($leaveTypes[$employee->id][$dateKey] ?? optional($leaveRequest)->leave_type_id)
                    : null;
                $leavePart = $status === PayrollConstants::ATTENDANCE_LEAVE
                    ? ($leaveParts[$employee->id][$dateKey] ?? 'full')
                    : null;
                if ($status === PayrollConstants::ATTENDANCE_LEAVE && ! $leaveTypeId) {
                    // "Auto": book it to EL, else CL, else SL, else unpaid.
                    $leaveTypeId = $this->autoLeaveTypeId($employee, $date, in_array($leavePart, ['first_half', 'second_half'], true) ? 0.5 : 1.0, $taken);
                }

                $entry = $existing->get($employee->id . '_' . $dateKey);
                // A half-absent day (Quick Attendance) still absent on the sheet stays half.
                if ($status === PayrollConstants::ATTENDANCE_ABSENT && $entry && (int) $entry->status === $status
                    && in_array($entry->leave_day_part, ['first_half', 'second_half'], true)) {
                    $leavePart = $entry->leave_day_part;
                }
                if ($entry && (int) $entry->status === $status && (int) $entry->leave_type_id === (int) $leaveTypeId
                    && ($entry->leave_day_part ?: null) === ($leavePart ?: null)) {
                    continue;
                }
                $values = [
                    'status' => $status,
                    'leave_type_id' => $leaveTypeId ?: null,
                    'leave_day_part' => $leavePart ?: null,
                    'remarks' => $this->attendanceRemark($status, $date),
                ];
                if ($entry) {
                    $updates[json_encode($values)][] = $entry->id;
                } else {
                    $inserts[] = $values + ['employee_id' => $employee->id, 'attendance_date' => $dateKey, 'created_at' => $now, 'updated_at' => $now];
                }
                $changed[$employee->id] = true;
            }
        }

        // A few bulk queries instead of one or two per day (a whole sheet is thousands of days).
        // Locked months and days before joining were left out above, as the model checks would.
        DB::transaction(function () use ($updates, $inserts, $now) {
            foreach ($updates as $json => $ids) {
                foreach (array_chunk($ids, 1000) as $chunk) {
                    AttendanceEntry::whereIn('id', $chunk)->update(json_decode($json, true) + ['updated_at' => $now]);
                }
            }
            foreach (array_chunk($inserts, 500) as $chunk) {
                AttendanceEntry::insert($chunk);
            }
        });

        // What the model events do on a save: reports refreshed, the salary of each changed employee-month followed.
        if ($changed) {
            TableCache::touch('reports');
            $sync = app(\App\Support\PayrollSync::class);
            foreach (array_keys($changed) as $employeeId) {
                $sync->touch((int) $employeeId, $start);
            }
        }

        return $skipped;
    }

    /** Gives extra leave days (negative = takes back) to one employee for a year. */
    public function grantExtraLeave(array $data): LeaveAdjustment
    {
        $adjustment = LeaveAdjustment::create($data + [
            'granted_on' => Carbon::today()->toDateString(),
            'created_by' => optional(auth()->user())->id,
        ]);
        $this->forgetExtraLeave();
        TableCache::touch('reports');

        return $adjustment;
    }

    public function removeExtraLeave(LeaveAdjustment $adjustment): void
    {
        $adjustment->delete();
        $this->forgetExtraLeave();
        TableCache::touch('reports');
    }

    public function findEmployee(int $id): ?Employee
    {
        return Employee::find($id);
    }

    /** Extra leave given in a year (one employee or all), newest first, page by page. */
    public function extraLeaveGrants(int $year, ?Employee $employee, int $perPage)
    {
        return LeaveAdjustment::with(['employee', 'leaveType', 'creator'])
            ->where('year', $year)
            // Hidden leave types (Comp Off while switched off in Settings) are left out.
            ->whereIn('leave_type_id', LeaveType::query()->select('id'))
            ->when($employee, function ($query) use ($employee) {
                $query->where('employee_id', $employee->id);
            })
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** Gives these employees their own weekly off day (null = back to the company weekly off). */
    public function setEmployeeWeeklyOff(array $employeeIds, ?int $day): void
    {
        Employee::whereIn('id', $employeeIds)->get()->each(function (Employee $employee) use ($day) {
            $employee->update(['weekly_off_day' => $day]); // saved "WO" days are re-synced by the Employee "updated" listener
        });
    }

    /** Working employees whose weekly off is not the company one, grouped by day. */
    public function employeesWithOwnWeeklyOff(): Collection
    {
        return Employee::whereNotNull('weekly_off_day')
            ->whereIn('status', PayrollConstants::workingEmployeeStatuses())
            ->orderBySerial()
            ->get(['id', 'serial_no', 'employee_code', 'name', 'weekly_off_day'])
            ->groupBy('weekly_off_day')
            ->sortKeys();
    }

    public function workingEmployeesForWeeklyOff(): Collection
    {
        return Employee::whereIn('status', PayrollConstants::workingEmployeeStatuses())
            ->orderBySerial()
            ->get(['id', 'serial_no', 'employee_code', 'name', 'weekly_off_day']);
    }
    /** Employee ids whose attendance of this date's month is locked (salary transferred), or [0]. */
    private function lockedOn(string $date): array
    {
        return $this->lock()->lockedEmployeeIds(Carbon::parse($date)->format('Y-m')) ?: [0];
    }

    private function lock(): AttendanceLock
    {
        return app(AttendanceLock::class);
    }

    public function leaveTypesForSelect(): array
    {
        return $this->orderedLeaveTypes()
            ->pluck('name', 'id')
            ->toArray();
    }

    /** @param  array  $data  holiday columns, plus 'categories' (int[], [] = every category) when that migration has run */
    public function createHoliday(array $data): Holiday
    {
        $categories = $this->assertAllowedCategories($data, null);
        $data['company_id'] = $this->organization->defaultCompany()->id;
        unset($data['categories']);

        $holiday = Holiday::create($data);
        if ($categories !== null) {
            $holiday->syncCategories($categories);
        }
        $this->syncHolidayAttendance($holiday, null, null, $categories ?? []);

        return $holiday;
    }

    /**
     * Quick Holiday Calendar: several holidays at once, all or none.
     *
     * @param  array  $rows  each: holiday_date, name, type, categories (int[])
     */
    public function createHolidays(array $rows): int
    {
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                $this->createHoliday($row + ['status' => PayrollConstants::STATUS_ACTIVE]);
            }
        });

        return count($rows);
    }

    public function updateHoliday(Holiday $holiday, array $data): Holiday
    {
        $oldDate = optional($holiday->holiday_date)->toDateString();
        $oldCategories = \App\Support\HolidayCalendar::hasCategory() ? $holiday->categoryIds() : [];
        $categories = $this->assertAllowedCategories($data, $holiday);
        unset($data['categories']);
        $holiday->update($data);
        if ($categories !== null) {
            $holiday->syncCategories($categories);
        }
        $this->syncHolidayAttendance($holiday, $oldDate, $oldCategories, $categories ?? $oldCategories);

        return $holiday;
    }

    public function deactivateHoliday(Holiday $holiday): Holiday
    {
        $categories = \App\Support\HolidayCalendar::hasCategory() ? $holiday->categoryIds() : [];
        // Same rule as creating/editing: a category user may only touch a holiday that is exactly their own.
        $this->assertAllowedCategories(['type' => $holiday->type, 'categories' => $categories], $holiday);
        // Attendance first follows the holiday being off, then the holiday is soft deleted.
        $holiday->update(['status' => PayrollConstants::STATUS_INACTIVE]);
        $this->syncHolidayAttendance($holiday, null, null, $categories);
        $holiday->delete();

        return $holiday;
    }

    /**
     * A category user's holiday (new or edited) is always exactly their own category, never everyone's,
     * another category's or several categories (checked again here: the request already keeps to this,
     * but a direct call must not be able to go around it). Returns the categories to sync, or null when
     * the migration has not run yet (then 'categories' in $data, if any, is ignored).
     */
    private function assertAllowedCategories(array $data, ?Holiday $existing): ?array
    {
        if (! \App\Support\HolidayCalendar::hasCategory()) {
            return null;
        }
        $categories = array_values(array_unique(array_map('intval', $data['categories'] ?? ($existing ? $existing->categoryIds() : []))));
        sort($categories);
        $limit = \App\Support\CategoryAccess::limit();
        $type = $data['type'] ?? optional($existing)->type;
        // Editing: the holiday must already be exactly theirs too (else editing would take over another one).
        $before = $existing ? $existing->categoryIds() : [$limit];
        if ($limit !== null && ($type === 'weekly_off' || optional($existing)->type === 'weekly_off' || $categories !== [$limit] || $before !== [$limit])) {
            \App\Support\CategoryAccess::deny();
        }

        return $categories;
    }

    public function createAttendance(array $data): AttendanceEntry
    {
        $this->lock()->assertAfterJoining((int) $data['employee_id'], $data['attendance_date']);
        $this->lock()->assertUnlocked((int) $data['employee_id'], $data['attendance_date']);

        return AttendanceEntry::updateOrCreate([
            'employee_id' => $data['employee_id'],
            'attendance_date' => $data['attendance_date'],
        ], $this->cleanAttendancePayload($data));
    }

    public function updateAttendance(AttendanceEntry $attendance, array $data): AttendanceEntry
    {
        $this->lock()->assertUnlocked((int) $attendance->employee_id, $attendance->attendance_date);
        $this->lock()->assertUnlocked((int) ($data['employee_id'] ?? $attendance->employee_id), $data['attendance_date'] ?? $attendance->attendance_date);
        $this->lock()->assertAfterJoining((int) ($data['employee_id'] ?? $attendance->employee_id), $data['attendance_date'] ?? $attendance->attendance_date);
        $attendance->update($this->cleanAttendancePayload($data));

        return $attendance;
    }

    public function deleteAttendance(AttendanceEntry $attendance): void
    {
        $this->lock()->assertUnlocked((int) $attendance->employee_id, $attendance->attendance_date);
        $attendance->delete();
    }

    public function createLeaveType(array $data): LeaveType
    {
        $data['company_id'] = $this->organization->defaultCompany()->id;

        return LeaveType::create($data);
    }

    public function updateLeaveType(LeaveType $leaveType, array $data): LeaveType
    {
        $leaveType->update($data);

        return $leaveType;
    }

    public function deactivateLeaveType(LeaveType $leaveType): LeaveType
    {
        $leaveType->update(['status' => PayrollConstants::STATUS_INACTIVE]);

        return $leaveType;
    }

    public function createLeaveRequest(array $data): LeaveRequest
    {
        $this->lock()->assertAfterJoining((int) $data['employee_id'], $data['start_date'], 'start_date');
        $this->lock()->assertUnlocked((int) $data['employee_id'], $data['start_date'], $data['end_date'], 'start_date');
        $data['days'] = $this->countLeaveDays($data['start_date'], $data['end_date'], (int) ($data['employee_id'] ?? 0) ?: null);

        $leaveRequest = LeaveRequest::create($data);
        $this->syncLeaveAttendance($leaveRequest);

        return $leaveRequest;
    }

    public function updateLeaveRequest(LeaveRequest $leaveRequest, array $data): LeaveRequest
    {
        $this->lock()->assertUnlocked((int) $leaveRequest->employee_id, $leaveRequest->start_date, $leaveRequest->end_date, 'start_date');
        $this->lock()->assertUnlocked((int) ($data['employee_id'] ?? $leaveRequest->employee_id), $data['start_date'], $data['end_date'], 'start_date');
        $this->lock()->assertAfterJoining((int) ($data['employee_id'] ?? $leaveRequest->employee_id), $data['start_date'], 'start_date');
        $oldStart = Carbon::parse($leaveRequest->start_date);
        $oldEnd = Carbon::parse($leaveRequest->end_date);
        $data['days'] = $this->countLeaveDays($data['start_date'], $data['end_date'], (int) ($data['employee_id'] ?? 0) ?: null);
        $leaveRequest->update($data);
        $this->syncLeaveAttendance($leaveRequest, $oldStart, $oldEnd);

        return $leaveRequest;
    }

    public function updateLeaveRequestStatus(LeaveRequest $leaveRequest, int $status): LeaveRequest
    {
        $this->lock()->assertUnlocked((int) $leaveRequest->employee_id, $leaveRequest->start_date, $leaveRequest->end_date, 'status');
        $oldStart = Carbon::parse($leaveRequest->start_date);
        $oldEnd = Carbon::parse($leaveRequest->end_date);
        $leaveRequest->update(['status' => $status]);
        $this->syncLeaveAttendance($leaveRequest, $oldStart, $oldEnd);

        return $leaveRequest;
    }

    public function deleteLeaveRequest(LeaveRequest $leaveRequest): void
    {
        $this->lock()->assertUnlocked((int) $leaveRequest->employee_id, $leaveRequest->start_date, $leaveRequest->end_date, 'start_date');
        $this->clearLeaveAttendance($leaveRequest, Carbon::parse($leaveRequest->start_date), Carbon::parse($leaveRequest->end_date));
        $leaveRequest->delete();
    }

    public function countLeaveDays(string $startDate, string $endDate, ?int $employeeId = null): float
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();
        $employee = $employeeId ? Employee::find($employeeId) : null;
        $holidayDates = $this->activeHolidayDates($start, $end, $employee);
        $weeklyOffDays = \App\Support\WeeklyOff::daysFor($employee);
        $days = 0;

        // Weekly offs (Sunday, or the employee's own off day) and holidays inside a leave are paid days off, not leave days.
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if (in_array((int) $date->dayOfWeek, $weeklyOffDays, true) || in_array($date->toDateString(), $holidayDates, true)) {
                continue;
            }
            $days++;
        }

        return (float) $days;
    }

    public function overlappingLeaveRequest(int $employeeId, string $startDate, string $endDate, ?int $ignoreId = null): ?LeaveRequest
    {
        return LeaveRequest::where('employee_id', $employeeId)
            ->where('status', '!=', PayrollConstants::LEAVE_REJECTED)
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->when($ignoreId, function ($query) use ($ignoreId) {
                $query->where('id', '!=', $ignoreId);
            })
            ->first();
    }

    /** Y-m-d dates of this employee's holidays (no employee: only the holidays for everyone). */
    public function activeHolidayDates(Carbon $start, Carbon $end, ?Employee $employee = null): array
    {
        return \App\Support\HolidayCalendar::datesFor($employee, $start, $end);
    }

    /** date => name of this employee's holidays: the ones for everyone and their category's. */
    public function activeHolidayMap(Carbon $start, Carbon $end, ?Employee $employee = null): Collection
    {
        return \App\Support\HolidayCalendar::forEmployee($employee, $start, $end);
    }

    public function activeWeeklyOffDaysFromHolidayRules(): array
    {
        return \App\Support\WeeklyOff::defaultDays();
    }

    /**
     * Attendance follows the holiday: its employees (everyone, or its category's) get "H" on its date; when it
     * moves, changes category or goes inactive, the days it no longer covers lose their "H" (unless another
     * holiday still covers them).
     */
    /**
     * @param  array|null  $oldCategories  the categories before the change ([] = everyone), null when it's a new holiday
     * @param  array  $newCategories  the categories after the change ([] = everyone)
     */
    private function syncHolidayAttendance(Holiday $holiday, ?string $oldDate = null, ?array $oldCategories = null, array $newCategories = []): void
    {
        TableCache::touch('reports');
        if ($holiday->type === 'weekly_off') {
            // Company weekly off changed: days that are no longer off lose their automatic "WO".
            \App\Support\WeeklyOff::forget();
            $this->resyncWeeklyOff();

            return;
        }
        \App\Support\HolidayCalendar::forget();

        $newDate = optional($holiday->holiday_date)->toDateString();
        $sameCategories = $oldCategories !== null && $oldCategories === $newCategories;

        if ($oldDate && ($oldDate !== $newDate || ! $sameCategories)) {
            $this->releaseHoliday($oldDate, $oldCategories ?? [], 'Holiday moved from calendar');
        }

        if (! $newDate) {
            return;
        }

        if ($holiday->status !== PayrollConstants::STATUS_ACTIVE) {
            $this->releaseHoliday($newDate, $newCategories, 'Holiday inactive in calendar');

            return;
        }

        $date = Carbon::parse($newDate);

        // Employees whose salary of that month is transferred keep their attendance as it was.
        Employee::whereIn('status', PayrollConstants::workingEmployeeStatuses())->whereNotIn('id', $this->lockedOn($newDate))
            ->when($newCategories, function ($query) use ($newCategories) {
                $query->whereIn('employee_category_id', $newCategories);
            })
            ->whereDate('joining_date', '<=', $newDate)->get()->each(function (Employee $employee) use ($newDate, $date, $holiday) {
            // On the employee's own weekly off it stays a weekly off; otherwise it is the holiday.
            $weeklyOff = \App\Support\WeeklyOff::isOff($employee, $date);
            $status = $weeklyOff ? PayrollConstants::ATTENDANCE_WEEKLY_OFF : PayrollConstants::ATTENDANCE_HOLIDAY;
            $remarks = $weeklyOff ? \App\Support\WeeklyOff::label($date) : $holiday->name;
            AttendanceEntry::updateOrCreate([
                'employee_id' => $employee->id,
                'attendance_date' => $newDate,
            ], [
                'status' => $status,
                'remarks' => $remarks,
            ]);
        });
    }

    /** The "H" days on $date of a holiday's employees (everyone, or these categories') that no holiday covers now. */
    private function releaseHoliday(string $date, array $categoryIds, string $remarks): void
    {
        $day = Carbon::parse($date);
        $ids = AttendanceEntry::with('employee')
            ->where('attendance_date', $date)
            ->whereNotIn('employee_id', $this->lockedOn($date))
            ->where('status', PayrollConstants::ATTENDANCE_HOLIDAY)
            ->when($categoryIds, function ($query) use ($categoryIds) {
                $query->whereHas('employee', function ($employee) use ($categoryIds) {
                    $employee->whereIn('employee_category_id', $categoryIds);
                });
            })
            ->get()
            ->reject(function (AttendanceEntry $entry) use ($day, $date) {
                return $entry->employee && \App\Support\HolidayCalendar::forEmployee($entry->employee, $day, $day)->has($date);
            })
            ->pluck('id');
        if ($ids->isNotEmpty()) {
            AttendanceEntry::whereIn('id', $ids)->update([
                'status' => PayrollConstants::ATTENDANCE_ABSENT,
                'remarks' => $remarks,
            ]);
        }
    }

    /**
     * After a weekly off changes (company rule or an employee's own day): saved "WO" days that are
     * no longer off are cleared, so they show as working days again. Transferred months stay as they are.
     * Without $employee: everyone who follows the company weekly off.
     */
    public function resyncWeeklyOff(?Employee $employee = null): int
    {
        $employees = $employee ? collect([$employee]) : Employee::whereNull('weekly_off_day')->get();
        $lock = app(AttendanceLock::class);
        $cleared = 0;
        foreach ($employees as $person) {
            AttendanceEntry::where('employee_id', $person->id)
                ->where('status', PayrollConstants::ATTENDANCE_WEEKLY_OFF)
                ->get()
                ->each(function (AttendanceEntry $entry) use ($person, $lock, &$cleared) {
                    $date = Carbon::parse($entry->attendance_date);
                    if (! \App\Support\WeeklyOff::isOff($person, $date) && ! $lock->isLocked($person->id, $date)) {
                        $entry->delete();
                        $cleared++;
                    }
                });
        }
        TableCache::touch('reports');


        return $cleared;
    }

    public function attendanceForEmployeePeriod(Employee $employee, Carbon $start, Carbon $end): Collection
    {
        return AttendanceEntry::with('leaveType')
            ->where('employee_id', $employee->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->get();
    }

    public function approvedLeavesForEmployeePeriod(Employee $employee, Carbon $start, Carbon $end): Collection
    {
        return LeaveRequest::with('leaveType')
            ->where('employee_id', $employee->id)
            ->where('status', config('payroll.payroll_rules.paid_leave_status', PayrollConstants::LEAVE_APPROVED))
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->get();
    }

    public function visibleLeavesForPeriod(Carbon $start, Carbon $end): Collection
    {
        return LeaveRequest::with(['employee', 'leaveType'])
            ->where('status', '!=', PayrollConstants::LEAVE_REJECTED)
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->get();
    }

    public function approvedPaidLeavesUsedBefore(Employee $employee, LeaveType $leaveType, Carbon $beforeDate): float
    {
        return (float) AttendanceEntry::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
            ->whereDate('attendance_date', '<', $beforeDate->toDateString())
            ->whereYear('attendance_date', $beforeDate->year)
            ->get()
            ->sum(function (AttendanceEntry $entry) {
                return $entry->leave_day_part === 'first_half' || $entry->leave_day_part === 'second_half' ? 0.5 : 1.0;
            });
    }

    /**
     * Yearly paid leave of this type: the policy quota, plus what was left last year
     * (only for carry-forward leave such as EL), plus any extra days given to this employee.
     */
    public function paidLeaveEntitlement(Employee $employee, LeaveType $leaveType, int $year): float
    {
        if (! $leaveType->is_paid) {
            return 0.0;
        }

        return max(0, round(
            $this->baseLeaveEntitlement($employee, $leaveType, $year)
            + $this->carriedForward($employee, $leaveType, $year)
            + $this->extraLeave($employee, $leaveType, $year),
            2
        ));
    }

    /** Unused days of last year that move into this year (EL by default; see leave_policy.carry_forward_codes). */
    public function carriedForward(Employee $employee, LeaveType $leaveType, int $year): float
    {
        $codes = array_map('strtoupper', config('payroll.payroll_rules.leave_policy.carry_forward_codes', ['EL']));
        $previous = $year - 1;
        if (! $leaveType->is_paid || ! in_array(strtoupper((string) $leaveType->code), $codes, true)
            || ! $employee->joining_date || $employee->joining_date->year > $previous
            || $previous < $this->carryForwardStartYear()) {
            return 0.0;
        }

        $key = $employee->id . ':' . $leaveType->id . ':' . $year;
        if (! array_key_exists($key, $this->carryMemo)) {
            // Last year's full entitlement already includes what it carried in, so this adds up year after year.
            $left = max(0, $this->paidLeaveEntitlement($employee, $leaveType, $previous) - $this->leaveUsedInYear($employee, $leaveType, $previous));
            $cap = config('payroll.payroll_rules.leave_policy.carry_forward_max_days');
            $this->carryMemo[$key] = round($cap === null ? $left : min($left, (float) $cap), 2);
        }

        return $this->carryMemo[$key];
    }

    /**
     * First year whose unused leave may carry forward: years before the app was used have no
     * attendance, so they must not count as "all leave unused". Set leave_policy.carry_forward_start_year,
     * otherwise it is the year of the earliest attendance in the app. Older balances: add as extra leave.
     */
    public function carryForwardStartYear(): int
    {
        if ($this->carryStartYear === null) {
            $configured = config('payroll.payroll_rules.leave_policy.carry_forward_start_year');
            $first = $configured ?: AttendanceEntry::min('attendance_date');
            $this->carryStartYear = $configured ? (int) $configured : ($first ? (int) Carbon::parse($first)->year : (int) Carbon::today()->year);
        }

        return $this->carryStartYear;
    }
    /** Leave days of this type booked in attendance during a year (half day = 0.5). */
    public function leaveUsedInYear(Employee $employee, LeaveType $leaveType, int $year): float
    {
        $key = $employee->id . ':' . $leaveType->id;
        if (! isset($this->usedByYearMemo[$key])) {
            $this->usedByYearMemo[$key] = AttendanceEntry::where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
                ->selectRaw("YEAR(attendance_date) AS y, SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) AS total")
                ->groupBy('y')
                ->pluck('total', 'y')
                ->map(function ($total) {
                    return (float) $total;
                })
                ->all();
        }

        return (float) ($this->usedByYearMemo[$key][$year] ?? 0);
    }

    /** Extra days (Comp Off, special grant…) given to the employee for this leave type and year. */
    public function extraLeave(Employee $employee, LeaveType $leaveType, int $year): float
    {
        $key = $employee->id . ':' . $year;
        if (! isset($this->extraLeaveMemo[$key])) {
            $this->extraLeaveMemo[$key] = LeaveAdjustment::where('employee_id', $employee->id)
                ->where('year', $year)
                ->selectRaw('leave_type_id, SUM(days) AS total')
                ->groupBy('leave_type_id')
                ->pluck('total', 'leave_type_id')
                ->map(function ($total) {
                    return (float) $total;
                })
                ->all();
        }

        return (float) ($this->extraLeaveMemo[$key][$leaveType->id] ?? 0);
    }

    public function forgetExtraLeave(): void
    {
        $this->extraLeaveMemo = [];
        $this->carryMemo = [];
        $this->usedByYearMemo = [];
    }

    /** Policy quota only: yearly quota, prorated from joining, no EL during probation. */
    public function baseLeaveEntitlement(Employee $employee, LeaveType $leaveType, int $year): float
    {
        if (! $leaveType->is_paid) {
            return 0.0;
        }

        $annualQuota = (float) $leaveType->annual_quota;

        if ($annualQuota <= 0 || ! $employee->joining_date) {
            return 0.0;
        }

        $code = strtoupper((string) $leaveType->code);
        $joiningDate = $employee->joining_date->copy()->startOfDay();
        $yearStart = Carbon::create($year, 1, 1)->startOfDay();
        $yearEnd = Carbon::create($year, 12, 31)->endOfDay();

        if ($joiningDate->gt($yearEnd)) {
            return 0.0;
        }

        $entitlementStart = $joiningDate->gt($yearStart) ? $joiningDate->copy() : $yearStart->copy();
        $earnedLeaveCodes = collect(config('payroll.payroll_rules.leave_policy.earned_leave_codes', ['EL']))
            ->map(function ($leaveCode) {
                return strtoupper((string) $leaveCode);
            });

        if ($earnedLeaveCodes->contains($code)) {
            if ($employee->status === PayrollConstants::EMPLOYEE_PROBATION) {
                return 0.0;
            }

            $probationMonths = (int) config('payroll.payroll_rules.leave_policy.probation_months', 6);
            $probationEnd = $joiningDate->copy()->addMonthsNoOverflow($probationMonths);
            $entitlementStart = $probationEnd->gt($entitlementStart) ? $probationEnd : $entitlementStart;
        }

        if ($entitlementStart->gt($yearEnd)) {
            return 0.0;
        }

        $prorateCodes = collect(config('payroll.payroll_rules.leave_policy.prorate_paid_leave_codes', ['EL', 'CL', 'ML']))
            ->map(function ($leaveCode) {
                return strtoupper((string) $leaveCode);
            });

        if (! $prorateCodes->contains($code) && $joiningDate->lt($yearStart)) {
            return $annualQuota;
        }

        $eligibleMonths = 12 - ((int) $entitlementStart->month) + 1;

        return round(($annualQuota / 12) * $eligibleMonths, 2);
    }

    public function paidLeaveBalanceForRequest(LeaveRequest $leaveRequest): string
    {
        if (! $leaveRequest->leaveType || ! $leaveRequest->leaveType->is_paid) {
            return 'Unpaid';
        }

        $leaveRequest->loadMissing('employee', 'leaveType');

        if (! $leaveRequest->employee) {
            return '0.00 left';
        }

        // Same source as the employee's own balance: leave days actually booked in attendance.
        $used = (float) AttendanceEntry::where('employee_id', $leaveRequest->employee_id)
            ->where('leave_type_id', $leaveRequest->leave_type_id)
            ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
            ->whereYear('attendance_date', Carbon::parse($leaveRequest->start_date)->year)
            ->get()
            ->sum(function (AttendanceEntry $entry) {
                return $entry->leave_day_part === 'first_half' || $entry->leave_day_part === 'second_half' ? 0.5 : 1.0;
            });

        $remaining = max(0, $this->paidLeaveEntitlement(
            $leaveRequest->employee,
            $leaveRequest->leaveType,
            Carbon::parse($leaveRequest->start_date)->year
        ) - $used);

        return number_format($remaining, 2) . ' left';
    }

    public function leaveBalancesForEmployee(Employee $employee, ?int $year = null): Collection
    {
        $year = $year ?: Carbon::today()->year;

        return LeaveType::where('status', PayrollConstants::STATUS_ACTIVE)
            ->where('is_paid', true)
            ->where('code', '!=', 'LOP')
            ->get()
            ->sortBy(function (LeaveType $leaveType) {
                $order = array_search($leaveType->code, config('payroll.payroll_rules.attendance_leave_priority', ['CO', 'EL', 'CL', 'ML']), true);

                return ($order === false ? 99 : $order) . '-' . $leaveType->name;
            })
            ->map(function (LeaveType $leaveType) use ($employee, $year) {
                $used = (float) AttendanceEntry::where('employee_id', $employee->id)
                    ->where('leave_type_id', $leaveType->id)
                    ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
                    ->whereYear('attendance_date', $year)
                    ->get()
                    ->sum(function (AttendanceEntry $entry) {
                        return $entry->leave_day_part === 'first_half' || $entry->leave_day_part === 'second_half' ? 0.5 : 1.0;
                    });

                $quota = $this->paidLeaveEntitlement($employee, $leaveType, $year);

                return [
                    'type' => $leaveType,
                    'base' => $this->baseLeaveEntitlement($employee, $leaveType, $year),
                    'carried' => $this->carriedForward($employee, $leaveType, $year),
                    'extra' => $this->extraLeave($employee, $leaveType, $year),
                    'quota' => $quota,
                    'used' => $leaveType->is_paid ? $used : 0.0,
                    'remaining' => $leaveType->is_paid ? max(0, $quota - $used) : null,
                ];
            });
    }

    /**
     * A leave marked without a type is booked to the first paid leave that still has
     * balance, in the order of config payroll_rules.attendance_leave_priority
     * (EL → CL → SL). When none has balance it is booked as unpaid (LOP).
     * $taken carries days already booked in the same save, per leave type.
     */
    public function autoLeaveTypeId(Employee $employee, Carbon $date, float $days, array &$taken = []): ?int
    {
        $priority = config('payroll.payroll_rules.attendance_leave_priority', ['CO', 'EL', 'CL', 'ML']);
        $types = $this->orderedLeaveTypes()->filter(function (LeaveType $type) use ($priority) {
            return $type->is_paid && in_array(strtoupper((string) $type->code), $priority, true);
        });

        foreach ($types as $type) {
            if (! isset($taken[$type->id])) {
                $taken[$type->id] = (float) AttendanceEntry::where('employee_id', $employee->id)
                    ->where('leave_type_id', $type->id)
                    ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
                    ->whereYear('attendance_date', $date->year)
                    ->whereDate('attendance_date', '!=', $date->toDateString())
                    ->get()
                    ->sum(function (AttendanceEntry $entry) {
                        return in_array($entry->leave_day_part, ['first_half', 'second_half'], true) ? 0.5 : 1.0;
                    });
            }

            if ($this->paidLeaveEntitlement($employee, $type, $date->year) - $taken[$type->id] >= $days) {
                $taken[$type->id] += $days;

                return $type->id;
            }
        }

        return LeaveType::where('status', PayrollConstants::STATUS_ACTIVE)->where('is_paid', false)->orderBy('id')->value('id');
    }

    public function orderedLeaveTypes(): Collection
    {
        return LeaveType::where('status', PayrollConstants::STATUS_ACTIVE)
            ->get()
            ->sortBy(function (LeaveType $leaveType) {
                $order = array_search($leaveType->code, config('payroll.payroll_rules.attendance_leave_priority', ['CO', 'EL', 'CL', 'ML']), true);

                return ($order === false ? 99 : $order) . '-' . $leaveType->name;
            })
            ->values();
    }

    private function syncLeaveAttendance(LeaveRequest $leaveRequest, ?Carbon $oldStart = null, ?Carbon $oldEnd = null): void
    {
        if ($oldStart && $oldEnd) {
            $this->clearLeaveAttendance($leaveRequest, $oldStart, $oldEnd);
        }

        if ($leaveRequest->status !== config('payroll.payroll_rules.paid_leave_status', PayrollConstants::LEAVE_APPROVED)) {
            return;
        }

        $leaveRequest->loadMissing('leaveType');
        $label = optional($leaveRequest->leaveType)->name ?: 'Leave';
        $reason = $leaveRequest->reason ? ' - ' . $leaveRequest->reason : '';
        $start = Carbon::parse($leaveRequest->start_date);
        $end = Carbon::parse($leaveRequest->end_date);

        $employee = Employee::find($leaveRequest->employee_id);
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if (\App\Support\WeeklyOff::isOff($employee, $date) || $this->activeHolidayMap($date->copy(), $date->copy(), $employee)->has($date->toDateString())) {
                continue;
            }

            AttendanceEntry::updateOrCreate([
                'employee_id' => $leaveRequest->employee_id,
                'attendance_date' => $date->toDateString(),
            ], [
                'status' => PayrollConstants::ATTENDANCE_LEAVE,
                'leave_type_id' => $leaveRequest->leave_type_id,
                'leave_day_part' => 'full',
                'remarks' => $label . $reason,
            ]);
        }
    }

    private function clearLeaveAttendance(LeaveRequest $leaveRequest, Carbon $start, Carbon $end): void
    {
        TableCache::touch('reports');
        app(\App\Support\PayrollSync::class)->touchRange((int) $leaveRequest->employee_id, $start, $end);
        AttendanceEntry::where('employee_id', $leaveRequest->employee_id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
            ->delete();
    }

    private function cleanAttendancePayload(array $data): array
    {
        if ((int) ($data['status'] ?? 0) !== PayrollConstants::ATTENDANCE_LEAVE) {
            $data['leave_type_id'] = null;
            $data['leave_day_part'] = null;
        } else {
            $data['leave_day_part'] = $data['leave_day_part'] ?? 'full';
            $employee = empty($data['leave_type_id']) && ! empty($data['employee_id']) ? Employee::find($data['employee_id']) : null;
            if ($employee && ! empty($data['attendance_date'])) {
                $data['leave_type_id'] = $this->autoLeaveTypeId(
                    $employee,
                    Carbon::parse($data['attendance_date']),
                    in_array($data['leave_day_part'], ['first_half', 'second_half'], true) ? 0.5 : 1.0
                );
            }
        }

        return $data;
    }

    private function monthlySheetStatus(Employee $employee, Carbon $date, string $dateKey, ?string $entryStatus, ?LeaveRequest $leaveRequest, array $holidayDates): ?int
    {
        // A weekly off can be marked absent on the sheet: that Sunday is then not paid.
        if (\App\Support\WeeklyOff::isOff($employee, $date)) {
            return $entryStatus === 'absent' ? PayrollConstants::ATTENDANCE_ABSENT : PayrollConstants::ATTENDANCE_WEEKLY_OFF;
        }

        if (in_array($dateKey, $holidayDates, true)) {
            return PayrollConstants::ATTENDANCE_HOLIDAY;
        }

        // The sheet posts screen keys (present/absent/leave); store the number.
        $status = PayrollConstants::attendanceCode($entryStatus) ?: (
            $leaveRequest && $leaveRequest->status === config('payroll.payroll_rules.paid_leave_status', PayrollConstants::LEAVE_APPROVED)
                ? PayrollConstants::ATTENDANCE_LEAVE
                : null
        );

        if ($status === null) {
            return null;
        }

        return in_array($status, [
            PayrollConstants::ATTENDANCE_PRESENT,
            PayrollConstants::ATTENDANCE_ABSENT,
            PayrollConstants::ATTENDANCE_LEAVE,
            PayrollConstants::ATTENDANCE_WEEKLY_OFF,
            PayrollConstants::ATTENDANCE_HOLIDAY,
        ], true) ? $status : PayrollConstants::ATTENDANCE_ABSENT;
    }

    private function attendanceRemark(int $status, Carbon $date): string
    {
        if ($status === PayrollConstants::ATTENDANCE_WEEKLY_OFF) {
            return \App\Support\WeeklyOff::label($date);
        }

        if ($status === PayrollConstants::ATTENDANCE_HOLIDAY) {
            return 'Holiday calendar';
        }

        if ($status === PayrollConstants::ATTENDANCE_LEAVE) {
            return 'Manual leave';
        }

        return 'Monthly attendance sheet';
    }

    /**
     * @param  \Illuminate\Support\Collection|\App\Models\LeaveRequest[]  $leaveRequests
     */
    private function leaveMap($leaveRequests): Collection
    {
        $map = collect();

        $leaveRequests->each(function (LeaveRequest $leaveRequest) use ($map) {
            $start = Carbon::parse($leaveRequest->start_date);
            $end = Carbon::parse($leaveRequest->end_date);

            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                $map->put($leaveRequest->employee_id . '_' . $date->toDateString(), $leaveRequest);
            }
        });

        return $map;
    }
}
