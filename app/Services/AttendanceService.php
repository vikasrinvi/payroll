<?php

namespace App\Services;

use App\Models\AttendanceEntry;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Repositories\AttendanceRepository;

class AttendanceService
{
    private AttendanceRepository $attendance;

    public function __construct(AttendanceRepository $attendance)
    {
        $this->attendance = $attendance;
    }

    public function createHoliday(array $data): Holiday
    {
        return $this->attendance->createHoliday($data);
    }

    public function createHolidays(array $rows): int
    {
        return $this->attendance->createHolidays($rows);
    }

    public function updateHoliday(Holiday $holiday, array $data): Holiday
    {
        return $this->attendance->updateHoliday($holiday, $data);
    }

    public function deactivateHoliday(Holiday $holiday): Holiday
    {
        return $this->attendance->deactivateHoliday($holiday);
    }

    public function setEmployeeWeeklyOff(array $employeeIds, ?int $day): void
    {
        $this->attendance->setEmployeeWeeklyOff($employeeIds, $day);
    }

    public function createAttendance(array $data): AttendanceEntry
    {
        return $this->attendance->createAttendance($data);
    }

    public function updateAttendance(AttendanceEntry $attendance, array $data): AttendanceEntry
    {
        return $this->attendance->updateAttendance($attendance, $data);
    }

    public function deleteAttendance(AttendanceEntry $attendance): void
    {
        $this->attendance->deleteAttendance($attendance);
    }

    public function saveMonthlySheet(string $month, array $statuses, array $leaveTypes, array $leaveParts): int
    {
        return $this->attendance->saveMonthlySheet($month, $statuses, $leaveTypes, $leaveParts);
    }

    public function createLeaveType(array $data): LeaveType
    {
        return $this->attendance->createLeaveType($data);
    }

    public function updateLeaveType(LeaveType $leaveType, array $data): LeaveType
    {
        return $this->attendance->updateLeaveType($leaveType, $data);
    }

    public function deactivateLeaveType(LeaveType $leaveType): LeaveType
    {
        return $this->attendance->deactivateLeaveType($leaveType);
    }

    public function createLeaveRequest(array $data): LeaveRequest
    {
        return $this->attendance->createLeaveRequest($data);
    }

    public function updateLeaveRequest(LeaveRequest $leaveRequest, array $data): LeaveRequest
    {
        return $this->attendance->updateLeaveRequest($leaveRequest, $data);
    }

    public function updateLeaveRequestStatus(LeaveRequest $leaveRequest, int $status): LeaveRequest
    {
        return $this->attendance->updateLeaveRequestStatus($leaveRequest, $status);
    }

    public function deleteLeaveRequest(LeaveRequest $leaveRequest): void
    {
        $this->attendance->deleteLeaveRequest($leaveRequest);
    }
}
