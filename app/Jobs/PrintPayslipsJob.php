<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Models\PayrollEmployee;
use App\Services\PayslipPrinter;
use App\Support\ActivityLogger;

/** Payroll → Payslips → Print: one PDF of the chosen payslips, made in the background. */
class PrintPayslipsJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $ids = array_map('intval', $task->payload['ids'] ?? []);
        $order = array_flip($ids);
        $slips = PayrollEmployee::whereIn('id', $ids)->get()->sortBy(function (PayrollEmployee $slip) use ($order) {
            return $order[$slip->id] ?? PHP_INT_MAX;
        })->values();
        $this->progress($task, 10);

        $path = app(PayslipPrinter::class)->render($slips, $task->payload['options'] ?? PayslipPrinter::options([]), 'payslips-' . $slips->count());
        $this->keepFile($task, $path, 'payslips-' . now()->format('Ymd-His') . '.pdf');
        app(ActivityLogger::class)->log('payroll', 'payslips_print', trans_choice(':count payslip|:count payslips', $slips->count()), ['count' => $slips->count()]);

        return trans_choice('messages.tasks.payslips_ready', $slips->count(), ['count' => $slips->count()]);
    }
}
