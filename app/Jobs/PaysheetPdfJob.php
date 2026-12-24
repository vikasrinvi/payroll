<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Models\PayrollRun;
use App\Repositories\PaysheetRepository;
use App\Services\PdfRenderer;
use App\Support\ActivityLogger;
use App\Support\PaysheetColumns;
use Carbon\Carbon;

/** Payroll run → Download → PDF of the paysheet, made in the background. */
class PaysheetPdfJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $run = PayrollRun::with('period')->findOrFail($task->payload['run_id']);
        $data = app(PaysheetRepository::class)->forRun($run, (bool) ($task->payload['details'] ?? false), $task->payload['from'] ?? null, $task->payload['to'] ?? null, $task->payload['category'] ?? null, $task->payload['filters'] ?? []);
        $this->progress($task, 30);
        // In the order sorted on screen; lines hidden in Columns (e.g. DA under Basic) are left out, as on screen.
        $allGroups = PaysheetColumns::groups($data['sheet'], $data['totals'], $data['leaveCodes']);
        $data['sheet'] = PaysheetColumns::sorted($allGroups, $data['sheet'], $task->payload['sort'] ?? null);
        $groups = PaysheetColumns::withoutLines($allGroups, $task->payload['hide'] ?? null);
        $keys = PaysheetColumns::chosen($groups, $task->payload['cols'] ?? null);
        $monthLabel = Carbon::createFromFormat('Y-m', $run->period->period_key)->format('F Y');
        $printedOn = now()->timezone(config('payroll.display_timezone'));
        $fileName = 'Paysheet-' . $run->period->period_key . '-run-' . $run->id;

        // Page picked beside Print (A4 landscape unless another size / portrait was chosen).
        $paper = $task->payload['paper'] ?? null;
        $paper = array_key_exists((string) $paper, config('payroll.payslip_print.papers')) ? $paper : 'a4';
        $portrait = ($task->payload['orientation'] ?? null) === 'portrait';
        $pageSize = $paper . ' ' . ($portrait ? 'portrait' : 'landscape');
        // Printable width in mm (less the 10 mm margin on each side): a wider table is made smaller to fit it.
        $size = config('payroll.payslip_print.papers')[$paper];
        $pageWidthMm = ($portrait ? $size['width'] : $size['height']) - 20;
        // Printable height (less the same margins): rows are put one table per page, each with the heading.
        $pageHeightMm = ($portrait ? $size['height'] : $size['width']) - 20;

        $html = view('payroll.paysheet-pdf', $data + compact('groups', 'keys', 'monthLabel', 'printedOn', 'pageSize', 'pageWidthMm', 'pageHeightMm'))->render();
        $this->progress($task, 60);
        $path = app(PdfRenderer::class)->render($html, $fileName, 600);
        $this->keepFile($task, $path, $fileName . '.pdf');
        app(ActivityLogger::class)->log('payroll', 'report_export', 'Paysheet ' . $monthLabel . ' (pdf)', ['run' => $run->id]);

        return __('messages.tasks.paysheet_ready', ['month' => $monthLabel]);
    }
}
