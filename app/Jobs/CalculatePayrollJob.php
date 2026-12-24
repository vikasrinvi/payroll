<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Services\PayrollRunService;
use App\Support\ActivityLogger;
use Carbon\Carbon;

/** Salary Register → Calculate Payroll for a month, in the background. */
class CalculatePayrollJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $month = $task->payload['month'];
        // only_existing: the automatic refresh of an outdated month (salaries already there, nobody added).
        $run = app(PayrollRunService::class)->calculateDraft($month, ! empty($task->payload['only_existing']));
        $generated = (int) ($run->generated_count ?? 0);
        $updated = (int) ($run->recalculated_count ?? 0);
        $skipped = (int) ($run->skipped_count ?? 0);

        $parts = [];
        if ($generated > 0) {
            $parts[] = __('messages.payroll.generated', ['count' => $generated]);
        }
        if ($updated > 0) {
            $parts[] = __('messages.payroll.updated', ['count' => $updated]);
        }
        $message = $parts
            ? __('messages.payroll.calculated', ['parts' => implode(__('messages.payroll.parts_joiner'), $parts)])
            : __('messages.payroll.nothing_to_generate');
        if ($skipped > 0) {
            $message .= ' ' . __('messages.payroll.skipped_unmarked', ['count' => $skipped]);
        }
        app(ActivityLogger::class)->log('payroll', 'generated', __('activity.subjects.PayrollEmployee') . ' – ' . Carbon::createFromFormat('Y-m', $month)->format('M Y'),
            ['result' => $message, 'generated' => $generated, 'updated' => $updated, 'skipped' => $skipped]);

        return $message;
    }
}
