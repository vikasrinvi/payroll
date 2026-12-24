<?php

namespace App\Jobs;

use App\Models\BackgroundTask;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A background job that keeps its task row up to date: running, progress, then done with its message
 * (and file), or failed with the reason. Runs as the user who started it (activity log, permissions).
 */
abstract class TrackedJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Long runs are fine: no time limit in the worker, one try (a salary run is not repeated by itself). */
    public $timeout = 0;
    public $tries = 1;

    protected int $taskId;

    public function __construct(int $taskId)
    {
        $this->taskId = $taskId;
    }

    /** Does the work; returns the message shown when it is done. */
    abstract protected function run(BackgroundTask $task): string;

    public function handle(): void
    {
        $task = BackgroundTask::find($this->taskId);
        if (! $task || $task->isFinished()) {
            return;
        }
        $task->update(['status' => BackgroundTask::RUNNING, 'started_at' => now(), 'progress' => 1]);
        $previousUser = Auth::user();
        if ($task->user) {
            Auth::setUser($task->user);
        }

        try {
            @set_time_limit(0);
            // Logged in the Activity Log like the page it came from (as $task->user).
            $message = app(\App\Support\ActivityLogger::class)->inJob(function () use ($task) {
                return $this->run($task);
            });
            $task->update(['status' => BackgroundTask::DONE, 'progress' => 100, 'message' => $message, 'finished_at' => now()]);
        } catch (\Throwable $error) {
            $reason = $error instanceof ValidationException
                ? collect($error->errors())->flatten()->first()
                : __('messages.tasks.failed_reason', ['label' => $task->label]);
            if (! $error instanceof ValidationException) {
                Log::error('Background task failed.', ['task' => $task->id, 'type' => $task->type, 'error' => $error->getMessage()]);
            }
            $task->update(['status' => BackgroundTask::FAILED, 'message' => $reason, 'finished_at' => now()]);
        } finally {
            if ($previousUser) {
                Auth::setUser($previousUser);
            }
        }
    }

    /** Keeps a file the work made (e.g. a PDF) with the task, for its owner to open. */
    protected function keepFile(BackgroundTask $task, string $path, string $fileName): void
    {
        $directory = storage_path('app/task-files');
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $target = $directory . DIRECTORY_SEPARATOR . $task->id . '-' . preg_replace('/[^A-Za-z0-9_.-]+/', '-', $fileName);
        rename($path, $target);
        $task->update(['file_path' => 'task-files/' . basename($target), 'file_name' => $fileName]);
    }

    protected function progress(BackgroundTask $task, int $percent): void
    {
        $task->update(['progress' => max(1, min(99, $percent))]);
    }
}
