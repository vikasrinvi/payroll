<?php

namespace App\Http\Controllers\Concerns;

use App\Models\BackgroundTask;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * How a request that started background work answers: the file at once when it is already made
 * (quick work, or the "sync" queue in tests); otherwise "started" — JSON for the page, which follows
 * it (public/js/tasks.js) and downloads the file when it is ready, or a tab that waits for the file.
 */
trait RespondsWithTask
{
    protected function taskResponse(Request $request, BackgroundTask $task, bool $inline = false)
    {
        if ($task->status === BackgroundTask::FAILED) {
            throw ValidationException::withMessages(['task' => $task->message]);
        }
        if ($task->status === BackgroundTask::DONE && $task->file_path) {
            $path = storage_path('app/' . $task->file_path);
            $pdf = substr(strtolower((string) $task->file_name), -4) === '.pdf';
            $type = $pdf ? 'application/pdf' : 'text/csv; charset=UTF-8';
            if ($inline) {
                return response()->file($path, ['Content-Type' => $type, 'Content-Disposition' => 'inline; filename="' . $task->file_name . '"']);
            }

            return response()->download($path, $task->file_name, ['Content-Type' => $type]);
        }
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['message' => __('messages.tasks.started', ['label' => $task->label]), 'task' => $task->toClient()], 202);
        }

        return redirect()->route('tasks.wait', $task);
    }
}
