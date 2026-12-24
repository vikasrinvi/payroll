<?php

namespace App\Repositories;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Services\PayrollPolicyService;
use App\Support\PayrollConstants;
use Carbon\Carbon;

class SelfServiceRepository
{
    private AttendanceRepository $attendance;
    private PayrollPolicyService $payrollPolicy;

    public function __construct(AttendanceRepository $attendance, PayrollPolicyService $payrollPolicy)
    {
        $this->attendance = $attendance;
        $this->payrollPolicy = $payrollPolicy;
    }

    public function pageData(?Employee $employee, int $currentUserId, ?string $selectedMonth): array
    {
        $today = Carbon::today();
        $selectedMonth = $selectedMonth ?: $today->format('Y-m');
        $month = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth();

        if ($month->gt($today->copy()->startOfMonth())) {
            $month = $today->copy()->startOfMonth();
            $selectedMonth = $month->format('Y-m');
        }

        $base = [
            'employee' => $employee,
            'selectedMonth' => $selectedMonth,
            'monthOptions' => $this->monthOptions(),
            'todayDate' => $today->toDateString(),
            'isCurrentMonth' => $month->isSameMonth($today),
            'leaveMessage' => config('payroll.employee_leave_message'),
            'leaveFormFields' => config('payroll.forms.employee_leave_request'),
        ];

        if (! $employee) {
            return $base + [
                'attendanceDays' => [],
                'monthSummary' => [
                    'working_days' => 0,
                    'paid_leave_days' => 0,
                    'unpaid_days' => 0,
                    'weekly_off_days' => 0,
                    'holiday_days' => 0,
                ],
                'leaveBalances' => collect(),
                'leaveRequests' => collect(),
                'leaveTypeOptions' => [],
                'tagUserOptions' => [],
                'usersById' => collect(),
                'leaveMessageTemplate' => '',
                'payslips' => collect(),
            ];
        }

        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        return $base + [
            'attendanceDays' => $this->payrollPolicy->dailyAttendance($employee, $start, $end, null, null, true),
            'monthSummary' => $this->payrollPolicy->monthSummary($employee, $start, $end),
            'leaveBalances' => $this->attendance->leaveBalancesForEmployee($employee, $month->year),
            'leaveRequests' => $this->attendance->leaveRequestsForEmployee($employee),
            'leaveTypeOptions' => $this->attendance->leaveTypesForSelect(),
            'tagUserOptions' => $this->tagUserOptions($currentUserId),
            'usersById' => User::orderBy('name')->get()->keyBy('id'),
            'leaveMessageTemplate' => $this->leaveMessageTemplate($employee),
            'payslips' => PayrollEmployee::with(['run.period', 'items'])
                ->where('employee_id', $employee->id)
                ->where('status', PayrollConstants::PAYROLL_PAID)
                ->whereHas('run.period')
                ->latest()
                ->get(),
        ];
    }

    public function logToday(Employee $employee): array
    {
        $now = Carbon::now(config('app.timezone', 'Asia/Kolkata'));
        $today = $now->toDateString();
        $time = $now->format('H:i');
        $entry = AttendanceEntry::firstOrNew([
            'employee_id' => $employee->id,
            'attendance_date' => $today,
        ]);

        $isWeeklyOff = \App\Support\WeeklyOff::isOff($employee, $now);
        $holidayName = $this->attendance->activeHolidayMap($now->copy()->startOfDay(), $now->copy()->startOfDay(), $employee)->get($today);
        if ($isWeeklyOff || $holidayName) {
            return ['entry' => $entry, 'message' => __('messages.self_service.day_off', ['day' => $holidayName ?: __('messages.self_service.weekly_off')])];
        }

        if ($entry->exists && (int) $entry->status === PayrollConstants::ATTENDANCE_LEAVE) {
            return ['entry' => $entry, 'message' => __('messages.self_service.on_leave')];
        }

        $entry->status = PayrollConstants::ATTENDANCE_PRESENT;

        if (! $entry->exists || ! $entry->in_time) {
            $entry->in_time = $time;
            $entry->remarks = 'Self attendance logged';
            $message = __('messages.self_service.time_in');
        } else {
            $entry->out_time = $time;
            $entry->work_hours = $this->workHours($today, $entry->in_time, $entry->out_time);
            $entry->remarks = 'Self attendance updated';
            $message = __('messages.self_service.time_out');
        }

        $entry->save();

        return ['entry' => $entry, 'message' => $message];
    }

    private function monthOptions(): array
    {
        $current = Carbon::today()->startOfMonth();
        $months = [];

        for ($index = 0; $index < 18; $index++) {
            $month = $current->copy()->subMonths($index);
            $months[$month->format('Y-m')] = $month->format('F Y');
        }

        return $months;
    }

    private function tagUserOptions(int $currentUserId): array
    {
        return User::where('id', '!=', $currentUserId)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(function (User $user) {
                return [$user->id => $user->name . ' - ' . $user->email];
            })
            ->toArray();
    }

    private function leaveMessageTemplate(Employee $employee): string
    {
        return "Dear Sir/Madam,\n\nI would like to apply for leave for the selected dates.\n\nLeave Type: Please select above\nEmployee: {$employee->name} ({$employee->employee_code})\nReason: Please write your reason here\n\nKindly approve my leave request.\n\nThank you.";
    }

    private function workHours(string $date, string $inTime, string $outTime): float
    {
        $in = Carbon::parse($date . ' ' . $inTime);
        $out = Carbon::parse($date . ' ' . $outTime);

        if ($out->lt($in)) {
            return 0.0;
        }

        return round($in->diffInMinutes($out) / 60, 2);
    }
}
