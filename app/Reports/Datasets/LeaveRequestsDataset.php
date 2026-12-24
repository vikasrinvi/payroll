<?php

namespace App\Reports\Datasets;

use App\Models\LeaveRequest;
use App\Reports\ReportDataset;
use App\Support\PayrollConstants;
use Illuminate\Support\Collection;

class LeaveRequestsDataset extends ReportDataset
{
    public function key(): string
    {
        return 'leave_requests';
    }

    public function label(): string
    {
        return 'Leave Register';
    }

    public function description(): string
    {
        return 'Every leave request in a date range: type, paid/unpaid, dates, days, status and reason.';
    }

    public function icon(): string
    {
        return 'ti ti-beach';
    }

    public function category(): string
    {
        return 'Attendance & Leave';
    }

    public function period(): ?string
    {
        return 'date_range';
    }

    public function periodLabel(): string
    {
        return 'Leave dates';
    }

    public function filters(): array
    {
        return ['department', 'employee', 'employee_status', 'leave_status', 'leave_type'];
    }

    public function defaultSort(): array
    {
        return ['start_date', 'asc'];
    }

    public function columns(): array
    {
        return $this->employeeColumns() + [
            'leave_type' => self::col('Leave Type', 'text', true, 'Leave'),
            'paid' => self::col('Paid Leave', 'yesno', true, 'Leave'),
            'start_date' => self::col('From', 'date', true, 'Leave'),
            'end_date' => self::col('To', 'date', true, 'Leave'),
            'days' => self::col('Days', 'days', true, 'Leave'),
            'status' => self::col('Status', 'text', true, 'Leave'),
            'reason' => self::col('Reason', 'text', false, 'Leave'),
            'applied_on' => self::col('Applied On', 'date', false, 'Leave'),
        ];
    }

    public function rows(array $params): Collection
    {
        $ids = $this->employeeIds($params);

        return LeaveRequest::with(['employee.department', 'employee.category', 'leaveType'])
            ->whereDate('start_date', '<=', $params['date_to'])
            ->whereDate('end_date', '>=', $params['date_from'])
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIn('employee_id', $ids ?: [0]);
            })
            ->when($params['leave_status'], function ($query, $statuses) {
                $query->whereIn('status', (array) $statuses);
            })
            ->when($params['leave_types'], function ($query, $types) {
                $query->whereIn('leave_type_id', $types);
            })
            ->get()
            ->map(function (LeaveRequest $leave) {
                return $this->employeeValues($leave->employee) + [
                    'leave_type' => optional($leave->leaveType)->name,
                    'paid' => (bool) optional($leave->leaveType)->is_paid,
                    'start_date' => optional($leave->start_date)->format('Y-m-d'),
                    'end_date' => optional($leave->end_date)->format('Y-m-d'),
                    'days' => (float) $leave->days,
                    'status' => PayrollConstants::leaveStatusLabel($leave->status),
                    'reason' => $leave->reason,
                    'applied_on' => optional($leave->created_at)->format('Y-m-d'),
                ];
            });
    }
}
