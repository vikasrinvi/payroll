<?php

namespace App\Console\Commands;

use App\Services\LegacyPayrollImporter;
use Illuminate\Console\Command;

/** CSV import of the old payroll system (see App\Services\LegacyPayrollImporter). Also on the Import page. */
class ImportLegacyPayroll extends Command
{
    protected $signature = 'payroll:import-legacy {folder : Folder with the CSV files} {--commit : Save the data (default is a trial run)}';

    protected $description = 'Import employees, designations, departments and salaries from the old payroll CSV export';

    public function handle(LegacyPayrollImporter $importer): int
    {
        $result = $importer->run($this->argument('folder'), (bool) $this->option('commit'));
        if (! $result['ok']) {
            $this->error($result['error']);

            return 1;
        }

        $this->info($result['commit'] ? 'Import saved.' : 'Trial run - nothing was saved. Run again with --commit to save.');
        $this->table(['What', 'Added', 'Updated'], collect($result['counts'])->map(function ($c, $what) {
            return [$what, $c['added'] ?? 0, $c['updated'] ?? 0];
        })->values()->all());

        $summary = LegacyPayrollImporter::summary($result['issues']);
        if ($summary) {
            $this->warn('Things to check (' . count($result['issues']) . '):');
            $this->table(['Column: what happened', 'Employees'], collect($summary)->map(function ($n, $key) {
                return [$key, $n];
            })->values()->all());
        }
        $this->line('Row-by-row list: ' . $result['report_file']);

        return 0;
    }
}
