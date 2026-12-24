<?php

namespace App\Tables;

use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Repositories\AttendanceRepository;
use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LeaveRequestsTable extends ServerTable
{
    private AttendanceRepository $attendance;

    public function __construct(AttendanceRepository $attendance)
    {
        $this->attendance = $attendance;
    }

    public function key(): string
    {
        return 'leave_requests';
    }

    public function permission(): string
    {
        return 'leaves.view';
    }

    protected function query(): Builder
    {
        return LeaveRequest::query()
            ->leftJoin('employees', 'employees.id', '=', 'leave_requests.employee_id')
            ->leftJoin('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->whereNull('employees.deleted_at')
            ->select('leave_requests.*')
            ->with(['employee', 'leaveType']);
    }

    protected function joinedTables(): array
    {
        return ['leave_requests', 'employees', 'leave_types'];
    }

    public function rowsView(): string
    {
        return 'attendance.partials.leave-request-rows';
    }

    protected function sorts(): array
    {
        return [
            'period' => 'leave_requests.start_date',
            'employee' => 'employees.name',
            'type' => 'leave_types.name',
            'days' => 'leave_requests.days',
            'status' => 'leave_requests.status',
        ];
    }

    public function defaultSort(): array
    {
        return ['period', 'desc'];
    }

    protected function searchColumns(): array
    {
        return ['employees.name', 'employees.employee_code', 'leave_types.name', 'leave_requests.reason'];
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => PayrollConstants::leaveStatusOptions()],
            'type' => ['label' => 'Leave type', 'options' => LeaveType::orderBy('name')->pluck('name', 'id')->all()],
            'department' => ['label' => 'Department', 'options' => Department::orderBy('name')->pluck('name', 'id')->all()],
        ];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        if ($name === 'status') {
            $query->whereIn('leave_requests.status', array_map('intval', $values));
        } elseif ($name === 'type') {
            $query->whereIn('leave_requests.leave_type_id', array_map('intval', $values));
        } elseif ($name === 'department') {
            $query->whereIn('employees.department_id', array_map('intval', $values));
        }
    }

    /** Paid balance is worked out only for the leaves on screen. */
    public function viewData(Collection $rows): array
    {
        return [
            'leaveBalances' => $rows->mapWithKeys(function (LeaveRequest $leave) {
                return [$leave->id => $this->attendance->paidLeaveBalanceForRequest($leave)];
            }),
        ];
    }

    public function csvColumns(): array
    {
        return [
            'Emp. Code' => function ($l) { return optional($l->employee)->employee_code; },
            'Employee' => function ($l) { return optional($l->employee)->name; },
            'Leave Type' => function ($l) { return optional($l->leaveType)->name; },
            'From' => function ($l) { return optional($l->start_date)->format('d-m-Y'); },
            'To' => function ($l) { return optional($l->end_date)->format('d-m-Y'); },
            'Days' => function ($l) { return (float) $l->days; },
            'Status' => function ($l) { return PayrollConstants::leaveStatusLabel($l->status); },
            'Reason' => function ($l) { return $l->reason; },
        ];
    }
}
