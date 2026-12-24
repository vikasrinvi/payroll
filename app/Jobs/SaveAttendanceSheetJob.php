<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Services\AttendanceService;
use Carbon\Carbon;

/** Attendance → Monthly Sheet → Save Attendance, in the background (many employees × days). */
class SaveAttendanceSheetJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $payload = $task->payload;
        $skipped = app(AttendanceService::class)->saveMonthlySheet(
            $payload['month'],
            $payload['status'] ?? [],
            $payload['leave_type'] ?? [],
            $payload['leave_part'] ?? []
        );

        // The salary of the changed employee-months is brought up to date here (a request does it in middleware SyncPayroll).
        $sync = app(\App\Support\PayrollSync::class);
        if ($sync->hasPending()) {
            $this->progress($task, 60);
            $sync->flush();
        }

        return $skipped
            ? __('messages.attendance.locked_rows_skipped', ['count' => $skipped])
            : __('messages.attendance.sheet_saved_month', ['month' => Carbon::createFromFormat('Y-m', $payload['month'])->format('M Y')]);
    }
}
