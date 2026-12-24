<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use App\Services\LegacyPayrollImporter;
use Illuminate\Support\Facades\File;

/**
 * Import Old Data: the trial (nothing saved) or the import of the uploaded CSVs, in the background.
 * The result (counts, what to check, the row-by-row report) is kept with the task for the page to show.
 */
class LegacyImportJob extends TrackedJob
{
    protected function run(BackgroundTask $task): string
    {
        $folder = $task->payload['folder'];
        $commit = (bool) ($task->payload['commit'] ?? false);
        $result = app(LegacyPayrollImporter::class)->run($folder, $commit);

        $task->update(['payload' => $task->payload + ['result' => [
            'ok' => $result['ok'],
            'error' => $result['error'],
            'commit' => $result['commit'],
            'counts' => $result['counts'],
            'summary' => LegacyPayrollImporter::summary($result['issues']),
            'issue_count' => count($result['issues']),
            'report_name' => $result['report_file'] ? basename($result['report_file']) : null,
        ]]]);
        if (! $result['ok']) {
            // The reason (e.g. a missing file) is shown as the task's message.
            throw \Illuminate\Validation\ValidationException::withMessages(['import' => $result['error']]);
        }
        if ($commit) {
            File::deleteDirectory($folder);
        }

        return __($commit ? 'messages.imports.saved' : 'messages.imports.checked');
    }
}
