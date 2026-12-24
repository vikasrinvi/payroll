<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Models\PayrollEmployee;
use App\Services\PayrollRunService;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Salary Register → Quick Arrears & Deductions → Save, in the background (rows were checked on Save). */
class QuickAdjustmentSaveJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $rows = $task->payload['rows'] ?? [];
        $service = app(PayrollRunService::class);
        $saved = DB::transaction(function () use ($rows, $service) {
            $count = 0;
            foreach (PayrollEmployee::whereIn('id', array_keys($rows))->get() as $salary) {
                $data = $rows[$salary->id];
                // The same save as ✎ Adjust on one salary (refuses a transferred one).
                $row = $service->saveAdjustments($salary, $data);
                app(ActivityLogger::class)->log('payroll', 'adjusted', null, [
                    'extra_earning' => Money::format((float) $data['extra_earning']) . (! empty($data['extra_earning_note']) ? ' (' . $data['extra_earning_note'] . ')' : ''),
                    'extra_deduction' => Money::format((float) $data['extra_deduction']) . (! empty($data['extra_deduction_note']) ? ' (' . $data['extra_deduction_note'] . ')' : ''),
                    'net_pay' => Money::format($row->net_pay),
                ], $row);
                $count++;
            }

            return $count;
        });

        return __('messages.payroll.quick_adjust_saved', ['count' => $saved]);
    }
}
