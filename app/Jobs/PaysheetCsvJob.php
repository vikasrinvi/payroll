<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Models\PayrollRun;
use App\Repositories\PaysheetRepository;
use App\Support\ActivityLogger;
use App\Support\CsvFile;
use App\Support\PaysheetColumns;
use App\Support\PaysheetXlsx;
use Carbon\Carbon;

/** Payroll run → Download → CSV of the paysheet, written a chunk at a time in the background. */
class PaysheetCsvJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $run = PayrollRun::with('period')->findOrFail($task->payload['run_id']);
        $data = app(PaysheetRepository::class)->forRun($run, (bool) ($task->payload['details'] ?? false), $task->payload['from'] ?? null, $task->payload['to'] ?? null, $task->payload['category'] ?? null, $task->payload['filters'] ?? []);
        $this->progress($task, 40);
        // In the order sorted on screen; lines hidden in Columns (e.g. DA under Basic) are left out, as on screen.
        $allGroups = PaysheetColumns::groups($data['sheet'], $data['totals'], $data['leaveCodes']);
        $data['sheet'] = PaysheetColumns::sorted($allGroups, $data['sheet'], $task->payload['sort'] ?? null);
        $groups = PaysheetColumns::withoutLines($allGroups, $task->payload['hide'] ?? null);
        $keys = PaysheetColumns::chosen($groups, $task->payload['cols'] ?? null);
        $monthLabel = Carbon::createFromFormat('Y-m', $run->period->period_key)->format('F Y');
        $printedOn = now()->timezone(config('payroll.display_timezone'));
        $fileName = 'Paysheet-' . $run->period->period_key . '-run-' . $run->id;

        $header = [
            'company' => strtoupper($data['company']),
            'title' => 'EMPLOYEE PAYSHEET FOR THE MONTH ' . strtoupper($monthLabel),
            'scope' => $data['scope'],
            'printed' => 'Printed On: ' . strtoupper($printedOn->format('d-M-y H:i:s')),
            'sheet' => 'Paysheet ' . $run->period->period_key,
            'paper' => $task->payload['paper'] ?? null,
            'orientation' => $task->payload['orientation'] ?? null,
        ];
        // Excel: laid out like the sheet on screen (headings / values one under the other, bands, borders);
        // "flat": one value per column, with the same merged title rows on top.
        $format = $task->payload['format'] ?? 'csv';
        if (in_array($format, ['xlsx', 'xlsx_flat'], true)) {
            $this->progress($task, 70);
            $path = $format === 'xlsx' ? PaysheetXlsx::write($groups, $keys, $data['sheet'], $header) : PaysheetXlsx::writeFlat($groups, $keys, $data['sheet'], $header);
            $this->keepFile($task, $path, $fileName . '.xlsx');
            app(ActivityLogger::class)->log('payroll', 'report_export', 'Paysheet ' . $monthLabel . ' (xlsx)', ['run' => $run->id]);

            return __('messages.tasks.paysheet_xlsx_ready', ['month' => $monthLabel]);
        }

        // CSV: data only (a CSV cannot merge or centre the title, so it has none), one value per column.
        $csv = new CsvFile($fileName);
        foreach (PaysheetColumns::csvRows($groups, $keys, $data['sheet']) as $row) {
            $csv->add($row);
        }
        $this->keepFile($task, $csv->close(), $fileName . '.csv');
        app(ActivityLogger::class)->log('payroll', 'report_export', 'Paysheet ' . $monthLabel . ' (csv)', ['run' => $run->id]);

        return __('messages.tasks.paysheet_csv_ready', ['month' => $monthLabel]);
    }
}
