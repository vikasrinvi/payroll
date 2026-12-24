<?php

namespace App\Console\Commands;

use App\Support\GeneratedFiles;
use Illuminate\Console\Command;

/** Deletes generated PDFs / exports older than the given hours (it also happens by itself). */
class CleanGeneratedFiles extends Command
{
    protected $signature = 'payroll:clean-files {--hours=24 : Keep files younger than this}';

    protected $description = 'Delete generated PDFs and exports (storage/app/pdf-work, task-files) older than a day';

    public function handle()
    {
        $deleted = GeneratedFiles::prune(max(0, (int) $this->option('hours')));
        $this->info("Deleted $deleted old generated file(s).");

        return 0;
    }
}
