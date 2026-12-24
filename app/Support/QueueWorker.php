<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Starts the background worker (php artisan payroll:work) when work is queued and none is running.
 * The worker stops by itself when the queue is empty. With the "sync" queue (tests) work runs at once.
 */
class QueueWorker
{
    public static function lockPath(): string
    {
        return storage_path('framework/queue-worker.lock');
    }

    public static function hasWaitingJobs(): bool
    {
        return config('queue.default') === 'database' && DB::table(config('queue.connections.database.table', 'jobs'))->exists();
    }

    /** Is a worker holding the lock right now? */
    public static function running(): bool
    {
        $lock = @fopen(self::lockPath(), 'c');
        if (! $lock) {
            return false;
        }
        $free = flock($lock, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($lock, LOCK_UN);
        }
        fclose($lock);

        return ! $free;
    }

    public static function ensureRunning(): void
    {
        if (config('queue.default') === 'sync' || self::running()) {
            return;
        }

        $php = escapeshellarg(self::phpBinary());
        $artisan = escapeshellarg(base_path('artisan'));
        $log = escapeshellarg(storage_path('logs/queue-worker.log'));
        if (DIRECTORY_SEPARATOR === '\\') {
            pclose(popen('start /B "" ' . $php . ' ' . $artisan . ' payroll:work >> ' . $log . ' 2>&1', 'r'));
        } else {
            // Detached from the web request: it keeps going after the page has answered.
            exec('nohup ' . $php . ' ' . $artisan . ' payroll:work >> ' . $log . ' 2>&1 &');
        }
        Log::info('Background worker started.');
    }

    /** The command-line PHP (the web server's own PHP may be php-fpm); QUEUE_PHP_BINARY can name it. */
    public static function phpBinary(): string
    {
        $configured = env('QUEUE_PHP_BINARY');
        if ($configured) {
            return $configured;
        }
        $binary = PHP_BINARY;
        if ($binary && ! preg_match('/fpm|cgi|apache|httpd/i', basename($binary)) && is_executable($binary)) {
            return $binary;
        }
        $versioned = '/usr/bin/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;

        return is_executable($versioned) ? $versioned : 'php';
    }
}
