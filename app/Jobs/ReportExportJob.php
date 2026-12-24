<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Reports\ReportEngine;
use App\Repositories\SettingRepository;
use App\Services\PdfRenderer;
use App\Support\ActivityLogger;
use App\Support\CsvFile;
use App\Support\PaysheetXlsx;
use Illuminate\Support\Str;

/** Payroll Reports → Download Excel / CSV / PDF and Print, made in the background (the CSV is written a chunk at a time). */
class ReportExportJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $engine = app(ReportEngine::class);
        if (($task->payload['params']['layout'] ?? 'table') === 'paysheet') {
            return $this->paysheet($task, $engine);
        }
        $format = in_array($task->payload['format'], ['pdf', 'xlsx'], true) ? $task->payload['format'] : 'csv';
        $result = $engine->run($task->payload['params'], false);
        $this->progress($task, 40);
        $fileName = Str::slug($result['title']) . '-' . now()->format('Ymd-His');
        app(ActivityLogger::class)->log('reports', 'report_export', $result['title'] . ' (' . strtoupper($format) . ')', [
            'filters' => implode(' · ', $result['summary']),
            'records' => $result['row_count'],
            'columns' => implode(', ', array_column($result['columns'], 'label')),
        ]);

        // The page picked on the report (A4 unless another was); Auto turns it sideways for many columns.
        $columns = $result['columns'];
        $papers = config('payroll.payslip_print.papers');
        $paper = array_key_exists((string) ($task->payload['paper'] ?? ''), $papers) ? $task->payload['paper'] : 'a4';
        $orientation = $task->payload['orientation'] ?? 'auto';
        $landscape = $orientation === 'auto' ? count($columns) > 7 : $orientation === 'landscape';

        $settings = app(SettingRepository::class)->all();
        $company = ($settings['report_company_name'] ?? null) ?: config('payroll_reports.company.name');
        $printedOn = now()->timezone(config('payroll.display_timezone'));

        if ($format === 'pdf') {
            $html = view('payroll.reports-pdf', [
                'result' => $result,
                'company' => $company,
                'printedOn' => $printedOn,
                'pageSize' => $paper . ' ' . ($landscape ? 'landscape' : 'portrait'),
                // Printable width in mm (less the 10 mm margin on each side): a wider table is made smaller to fit it.
                'pageWidthMm' => ($landscape ? $papers[$paper]['height'] : $papers[$paper]['width']) - 20,
                'generatedBy' => optional($task->user)->name,
            ])->render();
            $this->progress($task, 70);
            $this->keepFile($task, app(PdfRenderer::class)->render($html, $fileName, 600), $fileName . '.pdf');
        } elseif ($format === 'xlsx') {
            $path = PaysheetXlsx::writeReport($engine, $result, [
                'company' => mb_strtoupper($company),
                'title' => mb_strtoupper($result['title']),
                'scope' => implode(' · ', $result['summary']),
                'printed' => 'Printed On: ' . strtoupper($printedOn->format('d-M-y H:i:s')),
                // Excel refuses these characters in a sheet name.
                'sheet' => trim(preg_replace('/[\[\]:*?\/\\\\]+/', ' ', $result['title'])) ?: 'Report',
                'paper' => $paper,
                'orientation' => $landscape ? 'landscape' : 'portrait',
            ]);
            $this->keepFile($task, $path, $fileName . '.xlsx');
        } else {
            $csv = new CsvFile($fileName);
            foreach ($engine->csvRows($result) as $row) {
                $csv->add($row);
            }
            $this->keepFile($task, $csv->close(), $fileName . '.csv');
        }

        return __('messages.tasks.report_ready', ['title' => $result['title'], 'format' => $format === 'xlsx' ? 'Excel' : strtoupper($format), 'count' => $result['row_count']]);
    }

    /**
     * Salary Register shown as a Paysheet: the same PDF / Excel / CSV as the Paysheet page's Download, with the
     * columns and lines ticked and the order sorted on the sheet (the builder's own buttons: the usual columns).
     */
    private function paysheet(BackgroundTask $task, ReportEngine $engine): string
    {
        $params = $task->payload['params'];
        $data = $engine->paysheet($params);
        $this->progress($task, 40);
        $allGroups = \App\Support\PaysheetColumns::groups($data['sheet'], $data['totals'], $data['leaveCodes']);
        $data['sheet'] = \App\Support\PaysheetColumns::sorted($allGroups, $data['sheet'], $task->payload['sort'] ?? null);
        $groups = \App\Support\PaysheetColumns::withoutLines($allGroups, $task->payload['hide'] ?? null);
        $keys = \App\Support\PaysheetColumns::chosen($groups, $task->payload['cols'] ?? null);
        $printedOn = now()->timezone(config('payroll.display_timezone'));
        $fileName = $data['fileName'];
        $format = in_array($task->payload['format'], ['pdf', 'xlsx', 'xlsx_flat'], true) ? $task->payload['format'] : 'csv';
        $papers = config('payroll.payslip_print.papers');
        $paper = array_key_exists((string) ($task->payload['paper'] ?? ''), $papers) ? $task->payload['paper'] : 'a4';
        // A paysheet is wide: landscape unless portrait was picked.
        $portrait = ($task->payload['orientation'] ?? null) === 'portrait';
        app(ActivityLogger::class)->log('reports', 'report_export', $data['title'] . ' (Paysheet, ' . strtoupper($format === 'xlsx_flat' ? 'xlsx' : $format) . ')', [
            'filters' => implode(' · ', $data['summary']),
            'records' => $data['sheet']->count(),
        ]);

        if ($format === 'pdf') {
            $size = $papers[$paper];
            $html = view('payroll.paysheet-pdf', $data + [
                'groups' => $groups,
                'keys' => $keys,
                'monthLabel' => $data['sheetTitle'],
                'printedOn' => $printedOn,
                'pageSize' => $paper . ' ' . ($portrait ? 'portrait' : 'landscape'),
                'pageWidthMm' => ($portrait ? $size['width'] : $size['height']) - 20,
                'pageHeightMm' => ($portrait ? $size['height'] : $size['width']) - 20,
            ])->render();
            $this->progress($task, 70);
            $this->keepFile($task, app(PdfRenderer::class)->render($html, $fileName, 600), $fileName . '.pdf');
        } elseif ($format === 'xlsx' || $format === 'xlsx_flat') {
            $header = [
                'company' => strtoupper($data['company']),
                'title' => $data['sheetHeading'],
                'scope' => implode(' · ', $data['summary']),
                'printed' => 'Printed On: ' . strtoupper($printedOn->format('d-M-y H:i:s')),
                'sheet' => 'Paysheet',
                'paper' => $paper,
                'orientation' => $portrait ? 'portrait' : 'landscape',
            ];
            $this->progress($task, 70);
            $path = $format === 'xlsx' ? PaysheetXlsx::write($groups, $keys, $data['sheet'], $header) : PaysheetXlsx::writeFlat($groups, $keys, $data['sheet'], $header);
            $this->keepFile($task, $path, $fileName . '.xlsx');
        } else {
            $csv = new CsvFile($fileName);
            foreach (\App\Support\PaysheetColumns::csvRows($groups, $keys, $data['sheet']) as $row) {
                $csv->add($row);
            }
            $this->keepFile($task, $csv->close(), $fileName . '.csv');
        }

        return __('messages.tasks.report_ready', ['title' => $data['sheetTitle'], 'format' => $format === 'pdf' ? 'PDF' : ($format === 'csv' ? 'CSV' : 'Excel'), 'count' => $data['sheet']->count()]);
    }
}
