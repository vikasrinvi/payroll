<?php

namespace App\Console\Commands;

use App\Support\QueueWorker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Works through the background queue until it is empty, then stops. Started by the app itself when
 * work is queued (App\Support\QueueWorker), so no cron or Supervisor is needed. A lock file makes
 * sure only one runs at a time.
 */
class RunQueueWorker extends Command
{
    protected $signature = 'payroll:work';

    protected $description = 'Run queued background work (salary runs, PDFs, reports) until the queue is empty';

    public function handle()
    {
        $lock = fopen(QueueWorker::lockPath(), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->info('A worker is already running.');

            return 0;
        }

        // Work arriving while the last job finishes is picked up too: go round until nothing is left.
        do {
            Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 1, '--timeout' => 0, '--memory' => 1024, '--sleep' => 1]);
        } while (QueueWorker::hasWaitingJobs());
        // Tidy up when the work is done: generated files older than a day.
        \App\Support\GeneratedFiles::prune();

        flock($lock, LOCK_UN);
        fclose($lock);

        return 0;
    }
}
