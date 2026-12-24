<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/** Removes logs older than LOG_RETENTION_DAYS (config logging.retention_days; 0 = keep all). */
class LogRetention
{
    /** $folder: the logs folder (storage/logs unless another is given, e.g. a test's own folder). */
    public static function prune(?string $folder = null): int
    {
        $days = (int) config('logging.retention_days');
        if ($days <= 0) {
            return 0;
        }
        $oldest = Carbon::today()->subDays($days)->toDateString();
        $removed = 0;
        $folder = $folder ?? storage_path('logs');
        foreach (['error', 'info'] as $kind) {
            foreach (File::glob($folder . '/' . $kind . '/' . $kind . '-*.log') as $file) {
                if (preg_match('/-(\d{4}-\d{2}-\d{2})\.log$/', $file, $match) && $match[1] < $oldest && @unlink($file)) {
                    $removed++;
                }
            }
        }

        return $removed;
    }

    /** At most once a day. */
    public static function pruneToday(): void
    {
        // Tests move the clock (e.g. to 2030): every real log file would look old and be removed.
        if (app()->runningUnitTests()) {
            return;
        }
        if (Cache::add('logs-pruned:' . now()->toDateString(), true, now()->addDay())) {
            self::prune();
        }
    }
}
