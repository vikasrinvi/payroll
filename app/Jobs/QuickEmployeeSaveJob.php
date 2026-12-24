<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Services\QuickEmployeeSaver;

/** Employees → Quick Employee → Save, in the background (a wrong row fails the task with its message). */
class QuickEmployeeSaveJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        // The salaries these changes touch (PF, joining date…), brought up to date here (a request does it in middleware),
        // also when a wrong row fails the task: the right rows are saved.
        $sync = app(\App\Support\PayrollSync::class);
        try {
            [$added, $changed] = app(QuickEmployeeSaver::class)->save($task->payload['rows'] ?? []);
        } finally {
            if ($sync->hasPending()) {
                $sync->flush();
            }
        }

        return $added || $changed
            ? __('messages.employee.quick_saved', ['added' => $added, 'changed' => $changed])
            : __('messages.employee.quick_nothing');
    }
}
