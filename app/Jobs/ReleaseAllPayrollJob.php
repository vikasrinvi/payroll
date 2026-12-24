<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Services\PayrollRunService;
use App\Support\ActivityLogger;
use Carbon\Carbon;

/** Salary Register → Transfer All for a month, in the background. */
class ReleaseAllPayrollJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $month = $task->payload['month'];
        $result = app(PayrollRunService::class)->releaseAll($month);
        if ($result['released'] === 0 && $result['held'] > 0) {
            $message = __('messages.payroll.held_unmarked', ['count' => $result['held']]);
        } elseif ($result['released'] === 0) {
            $message = __('messages.payroll.nothing_to_transfer');
        } elseif ($result['generated'] > 0) {
            $message = __('messages.payroll.transferred_all_with_new', ['count' => $result['released'], 'new' => $result['generated']]);
        } else {
            $message = __('messages.payroll.transferred_all', ['count' => $result['released']]);
        }
        if ($result['released'] > 0 && $result['held'] > 0) {
            $message .= ' ' . __('messages.payroll.held_unmarked', ['count' => $result['held']]);
        }
        app(ActivityLogger::class)->log('payroll', 'transferred', __('activity.subjects.PayrollEmployee') . ' – ' . Carbon::createFromFormat('Y-m', $month)->format('M Y'),
            ['result' => $message, 'transferred' => $result['released'], 'generated' => $result['generated'], 'held' => $result['held']]);

        return $message;
    }
}
