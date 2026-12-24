<?php

namespace App\Services;

use App\Jobs\TrackedJob;
use App\Models\BackgroundTask;
use App\Models\User;
use App\Support\GeneratedFiles;
use App\Support\QueueWorker;

/**
 * Puts long work in the background: a task row the screens follow, the queued job, and the worker
 * started if none is running. With the "sync" queue (tests) the work is done before this returns.
 */
class BackgroundTaskService
{
    /** @param class-string<TrackedJob> $jobClass */
    public function start(?User $user, string $type, string $label, string $jobClass, array $payload = []): BackgroundTask
    {
        $task = BackgroundTask::create([
            'user_id' => optional($user)->id,
            'type' => $type,
            'label' => $label,
            'status' => BackgroundTask::QUEUED,
            'message' => __('messages.tasks.queued', ['label' => $label]),
            'payload' => $payload,
        ]);

        // Old generated files (older than a day) go, at most once an hour.
        GeneratedFiles::pruneNow();
        dispatch(new $jobClass($task->id));
        QueueWorker::ensureRunning();

        return $task->fresh();
    }
}
