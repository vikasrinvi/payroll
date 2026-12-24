<?php

namespace App\Reports\Datasets;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Reports\ReportDataset;
use App\Repositories\AttendanceRepository;
use App\Support\PayrollConstants;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Paid leave entitlement, used and balance per employee per leave type for a year. */
class LeaveBalanceDataset extends ReportDataset
{
    private AttendanceRepository $attendance;

    public function __construct(AttendanceRepository $attendance)
    {
        $this->attendance = $attendance;
    }

    public function key(): string
    {
        return 'leave_balance';
    }

    public function label(): string
    {
        return 'Leave Balance';
    }

    public function description(): string
    {
        return 'Paid leave entitlement, used and remaining per employee and leave type for the year.';
    }

    public function icon(): string
    {
        return 'ti ti-scale';
    }

    public function category(): string
    {
        return 'Attendance & Leave';
    }

    public function period(): ?string
    {
        return 'year';
    }

    public function filters(): array
    {
        return ['department', 'employee', 'employee_status', 'leave_type'];
    }

    public function defaultEmployeeStatus(): string
    {
        return 'working';
    }

    public function columns(): array
    {
        return ['year' => self::col('Year', 'text', false, 'Leave')]
            + $this->employeeColumns()
            + [
                'leave_type' => self::col('Leave Type', 'text', true, 'Leave'),
                'entitled' => self::col('Entitled', 'days', true, 'Leave'),
                'used' => self::col('Used', 'days', true, 'Leave'),
                'balance' => self::col('Balance', 'days', true, 'Leave'),
            ];
    }

    public function rows(array $params): Collection
    {
        $year = (int) $params['year'];
        $ids = $this->employeeIds($params);
        $types = LeaveType::where('status', PayrollConstants::STATUS_ACTIVE)
            ->where('is_paid', true)
            ->when($params['leave_types'], function ($query, $typeIds) {
                $query->whereIn('id', $typeIds);
            })
            ->orderBy('name')
            ->get();
        $employees = Employee::with(['department', 'category'])
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIn('id', $ids ?: [0]);
            })
            ->whereYear('joining_date', '<=', $year)
            ->get();

        // Used days from attendance, one grouped query for everybody.
        $used = DB::table('attendance_entries')
            ->whereNull('deleted_at')
            ->whereIn('employee_id', $employees->pluck('id')->all() ?: [0])
            ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
            ->whereYear('attendance_date', $year)
            ->selectRaw("employee_id, leave_type_id, SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) as days")
            ->groupBy('employee_id', 'leave_type_id')
            ->get()
            ->keyBy(function ($row) {
                return $row->employee_id . '|' . $row->leave_type_id;
            });

        $rows = collect();
        foreach ($employees as $employee) {
            foreach ($types as $type) {
                $entitled = $this->attendance->paidLeaveEntitlement($employee, $type, $year);
                $taken = (float) optional($used->get($employee->id . '|' . $type->id))->days;
                $rows->push(['year' => (string) $year] + $this->employeeValues($employee) + [
                    'leave_type' => $type->name,
                    'entitled' => $entitled,
                    'used' => $taken,
                    'balance' => max(0, round($entitled - $taken, 2)),
                ]);
            }
        }

        return $rows;
    }
}
