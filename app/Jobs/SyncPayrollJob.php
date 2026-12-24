<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Support\PayrollSync;

/** Salaries brought up to date after a big save (see middleware SyncPayroll), in the background. */
class SyncPayrollJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $sync = app(PayrollSync::class);
        $sync->restore($task->payload['state'] ?? []);
        [$recalculated, $corrections] = $sync->flush();

        return __('messages.tasks.payroll_sync_done', ['count' => $recalculated, 'corrections' => $corrections]);
    }
}
