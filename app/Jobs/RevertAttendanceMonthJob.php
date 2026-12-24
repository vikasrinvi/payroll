<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Repositories\AttendanceRepository;
use Carbon\Carbon;

/** Attendance → Revert Attendance of a month, in the background (one delete per day of every employee). */
class RevertAttendanceMonthJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $count = app(AttendanceRepository::class)->revertMonth($task->payload['month'], $task->payload['categories'] ?? []);

        // The salary of the changed employee-months is brought up to date here (a request does it in middleware SyncPayroll).
        $sync = app(\App\Support\PayrollSync::class);
        if ($sync->hasPending()) {
            $this->progress($task, 60);
            $sync->flush();
        }

        return __('messages.attendance.revert_done', ['count' => $count, 'month' => Carbon::createFromFormat('Y-m', $task->payload['month'])->format('F Y')]);
    }
}
