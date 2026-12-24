<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Repositories\QuickAttendanceRepository;

/** Attendance → Quick Attendance → Save, in the background (the rows were checked when Save was pressed). */
class QuickAttendanceSaveJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $saved = app(QuickAttendanceRepository::class)->save($task->payload['month'], $task->payload['rows'] ?? []);

        // The salary of the changed employee-months, brought up to date here (a request does it in middleware SyncPayroll).
        $sync = app(\App\Support\PayrollSync::class);
        if ($sync->hasPending()) {
            $this->progress($task, 60);
            $sync->flush();
        }

        return $saved
            ? __('messages.attendance.quick_saved', ['count' => $saved])
            : __('messages.attendance.quick_nothing');
    }
}
