<?php

namespace App\Http\Controllers;

use App\Models\BackgroundTask;
use Illuminate\Http\Request;

/** Background work as the screens see it: its status (polled), its file, and a page that waits for the file. */
class BackgroundTaskController extends Controller
{

    private \App\Repositories\BackgroundTaskRepository $backgroundTaskRepository;

    public function __construct(\App\Repositories\BackgroundTaskRepository $backgroundTaskRepository)
    {
        $this->backgroundTaskRepository = $backgroundTaskRepository;
    }
    public function show(Request $request, BackgroundTask $task)
    {
        $this->authorizeOwner($request, $task);

        return response()->json(['task' => $task->toClient()]);
    }

    /** Running and recently finished work of the user, so a page opened later still hears about it. */
    public function mine(Request $request)
    {
        $tasks = $this->backgroundTaskRepository->recentFor((int) $request->user()->id);

        return response()->json(['tasks' => $tasks->map->toClient()->values()]);
    }

    /** The file it made; a PDF opens in the browser, ready to print. */
    public function file(Request $request, BackgroundTask $task)
    {
        $this->authorizeOwner($request, $task);
        abort_unless($task->status === BackgroundTask::DONE && $task->file_path, 404);
        $path = storage_path('app/' . $task->file_path);
        abort_unless(is_file($path), 404, __('messages.tasks.file_gone'));
        $pdf = substr(strtolower((string) $task->file_name), -4) === '.pdf';

        return response()->file($path, [
            'Content-Type' => $pdf ? 'application/pdf' : 'application/octet-stream',
            'Content-Disposition' => ($pdf && ! $request->boolean('download') ? 'inline' : 'attachment') . '; filename="' . $task->file_name . '"',
        ]);
    }

    /** Opened in a new tab right away: says it is being made, then opens the file when it is ready. */
    public function wait(Request $request, BackgroundTask $task)
    {
        $this->authorizeOwner($request, $task);

        return view('tasks.wait', ['task' => $task]);
    }

    private function authorizeOwner(Request $request, BackgroundTask $task): void
    {
        abort_unless((int) $task->user_id === (int) $request->user()->id, 403);
    }
}
