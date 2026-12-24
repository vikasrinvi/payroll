<?php

namespace App\Support;

use App\Models\BackgroundTask;
use Illuminate\Support\Facades\Cache;

/**
 * Files the app makes on the way (PDFs being made, finished exports kept for download) are not kept
 * for ever: anything older than a day is deleted. Runs by itself — when background work starts and
 * after the worker finishes — at most once an hour; no cron is needed.
 */
class GeneratedFiles
{
    /** Folders under storage/app that only hold generated files. */
    public const FOLDERS = ['pdf-work', 'task-files'];

    public const KEEP_HOURS = 24;

    /** Deletes old files; returns how many. */
    public static function prune(int $hours = self::KEEP_HOURS): int
    {
        $before = time() - $hours * 3600;
        $deleted = 0;
        foreach (self::FOLDERS as $folder) {
            foreach (glob(storage_path('app/' . $folder . '/*')) ?: [] as $file) {
                if (is_file($file) && basename($file) !== '.gitignore' && filemtime($file) < $before && @unlink($file)) {
                    $deleted++;
                }
            }
        }
        if ($deleted) {
            // The task stays in the list; its file is simply gone.
            BackgroundTask::whereNotNull('file_path')->where('finished_at', '<', now()->subHours($hours))->update(['file_path' => null]);
        }

        return $deleted;
    }

    /** prune(), at most once an hour (cheap to call often). */
    public static function pruneNow(): void
    {
        if (Cache::add('generated-files-pruned', true, now()->addHour())) {
            self::prune();
        }
    }
}
