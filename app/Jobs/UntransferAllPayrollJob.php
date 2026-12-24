<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Services\PayrollRunService;
use App\Support\ActivityLogger;
use App\Support\Money;
use Carbon\Carbon;

/**
 * Salary Register → Untransfer All for a month, in the background (the password was checked and the popup
 * accepted before it was started). Each salary once; amounts kept as paid; each one in the Activity Log.
 */
class UntransferAllPayrollJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $month = $task->payload['month'];
        [$done, $skipped] = app(PayrollRunService::class)->untransferAll($month);
        $this->progress($task, 80);
        foreach ($done as $row) {
            app(ActivityLogger::class)->log('payroll', 'untransferred', null, [
                'net_pay' => Money::format($row->net_pay),
                'transferred_on' => optional($row->settled_at)->format('d M Y, h:i A'),
                'password_checked' => true,
                'untransfer_all' => true,
            ], $row);
        }

        return __('messages.payroll.untransferred_all', ['count' => $done->count(), 'month' => Carbon::createFromFormat('Y-m', $month)->format('F Y')])
            . ($skipped ? ' ' . __('messages.payroll.untransfer_all_skipped', ['names' => implode(', ', array_slice($skipped, 0, 10)) . (count($skipped) > 10 ? ' …' : '')]) : '');
    }
}
