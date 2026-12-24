<?php

namespace App\Repositories;

use App\Models\BackgroundTask;
use Illuminate\Support\Collection;

/** Reading background work (salary calculation, imports, saves…) that pages check on. */
class BackgroundTaskRepository
{
    /** The user's running work and what finished in the last 10 minutes (newest first, at most 20). */
    public function recentFor(int $userId): Collection
    {
        return BackgroundTask::where('user_id', $userId)
            ->where(function ($query) {
                $query->whereIn('status', [BackgroundTask::QUEUED, BackgroundTask::RUNNING])
                    ->orWhere('finished_at', '>=', now()->subMinutes(10));
            })
            ->latest('id')->limit(20)->get();
    }

    public function find(int $id): ?BackgroundTask
    {
        return BackgroundTask::find($id);
    }

    /**
     * Work of this type for this month (payload month) still queued or running; $withinMinutes ignores one stuck
     * for longer than that.
     */
    public function runningForMonth(string $type, string $month, ?int $withinMinutes = null): ?BackgroundTask
    {
        return BackgroundTask::where('type', $type)
            ->whereIn('status', [BackgroundTask::QUEUED, BackgroundTask::RUNNING])
            ->when($withinMinutes, function ($query) use ($withinMinutes) {
                $query->where('created_at', '>=', now()->subMinutes($withinMinutes));
            })
            ->get()
            ->first(function (BackgroundTask $task) use ($month) {
                return ($task->payload['month'] ?? null) === $month;
            });
    }
}
