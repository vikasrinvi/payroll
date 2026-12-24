<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Support\CsvFile;
use App\Tables\TableRegistry;
use Illuminate\Support\Str;

/**
 * "Download CSV" of a list (employees, salary heads…): everything that matches its search / filters,
 * read from the database 500 rows at a time and written to disk a chunk at a time, in the background.
 */
class TableCsvExportJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $definition = app(TableRegistry::class)->make($task->payload['table']);
        $state = $definition->state($task->payload['input'] ?? []);
        $time = function ($date) {
            return $date ? $date->copy()->timezone(config('payroll.display_timezone', 'Asia/Kolkata'))->format('d M Y, h:i A') : '';
        };
        $columns = $definition->csvColumns() + [
            'Added by' => function ($row) {
                return $row->auditName('creator');
            },
            'Added on' => function ($row) use ($time) {
                return $row->auditName('creator') !== '' ? $time($row->created_at) : '';
            },
            'Changed by' => function ($row) {
                return $row->auditName('updater');
            },
            'Changed on' => function ($row) use ($time) {
                return $row->auditName('updater') !== '' ? $time($row->updated_at) : '';
            },
        ];
        $title = $definition->config()['title'] ?? $task->payload['table'];
        $query = $definition->filteredQuery($state);
        $total = max(1, (clone $query)->toBase()->getCountForPagination());

        $csv = new CsvFile(Str::slug($title));
        $csv->add(array_keys($columns));
        foreach ($query->lazy(CsvFile::CHUNK) as $row) {
            // The line number goes along (Sr. No. columns count 1, 2, 3… in the file's order).
            $line = $csv->rows();
            $csv->add(array_map(function ($value) use ($row, $line) {
                return $value($row, $line);
            }, array_values($columns)));
            if ($csv->rows() % CsvFile::CHUNK === 0) {
                $this->progress($task, (int) ($csv->rows() * 100 / $total));
            }
        }
        $records = $csv->rows() - 1;
        $this->keepFile($task, $csv->close(), Str::slug($title) . '-' . now()->format('Ymd-His') . '.csv');

        return __('messages.tasks.csv_ready', ['title' => $title, 'count' => $records]);
    }
}
