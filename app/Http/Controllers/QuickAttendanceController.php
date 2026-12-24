<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Repositories\QuickAttendanceRepository;
use Carbon\Carbon;
use Illuminate\Http\Request;

class QuickAttendanceController extends Controller
{
    use RendersAjax;

    private QuickAttendanceRepository $quick;

    private \App\Repositories\BackgroundTaskRepository $backgroundTaskRepository;
    private \App\Services\BackgroundTaskService $backgroundTaskService;

    public function __construct(QuickAttendanceRepository $quick, \App\Repositories\BackgroundTaskRepository $backgroundTaskRepository, \App\Services\BackgroundTaskService $backgroundTaskService)
    {
        $this->backgroundTaskRepository = $backgroundTaskRepository;
        $this->backgroundTaskService = $backgroundTaskService;
        $this->quick = $quick;
    }

    public function index(Request $request)
    {
        $month = $this->month($request);

        return $this->renderPage($request, 'attendance.quick', $this->quick->sheet($month) + ['savingNow' => $this->savingNow($month)]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            // Rows travel as one JSON field so hundreds of employees never hit max_input_vars.
            'rows_json' => ['nullable', 'json'],
            'rows' => ['nullable', 'array'],
        ]);
        $rows = isset($data['rows_json']) ? (array) json_decode($data['rows_json'], true) : ($data['rows'] ?? []);

        // The last save is still running: rows changed here are saved right after it (a fixed row need not
        // wait); rows only sent as "not marked yet" may hold old numbers, so they must not overwrite that save.
        if ($this->savingNow($data['month'])) {
            $rows = array_filter($rows, function ($row) {
                return ! empty($row['dirty']);
            });
        }

        // Checked here; the saving runs in the background and the sheet is loaded again when it is done.
        // A wrong row does not stop the others: they are saved, and its message stays on screen until closed.
        $refused = [];
        $changes = 0;
        try {
            $changes = $this->quick->save($data['month'], $rows, false);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $refused = $e->errors();
            foreach (array_keys($refused) as $key) {
                unset($rows[explode('.', $key)[1] ?? '']);
            }
            $changes = $this->quick->save($data['month'], $rows, false);
        }

        $message = __('messages.attendance.quick_nothing');
        if ($changes) {
            $label = __('messages.tasks.label_quick_attendance', ['month' => Carbon::createFromFormat('Y-m', $data['month'])->format('M Y')]);
            $task = $this->backgroundTaskService->start($request->user(), \App\Models\BackgroundTask::TYPE_QUICK_ATTENDANCE,
                $label, \App\Jobs\QuickAttendanceSaveJob::class, [
                    'month' => $data['month'],
                    'rows' => $rows,
                    // A refused row stays on the page to be fixed: it is not loaded again.
                    'refresh' => $refused ? null : route('attendance.quick', ['month' => $data['month']]),
                ]);
            if ($task->status === \App\Models\BackgroundTask::FAILED) {
                throw \Illuminate\Validation\ValidationException::withMessages(['rows_json' => $task->message]);
            }
            if (! $task->isFinished()) {
                $message = __('messages.tasks.started', ['label' => $label]);
                if ($refused) {
                    return $this->refused($refused, $changes, $task);
                }
                if ($request->ajax()) {
                    return response()->json(['message' => $message, 'task' => $task->toClient()]);
                }

                return redirect()->route('attendance.quick', ['month' => $data['month']])->with('status', $message);
            }
            $message = $task->message;
        }
        if ($refused) {
            return $this->refused($refused, $changes);
        }

        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('attendance.quick', $this->quick->sheet($data['month']))->render(),
            ]);
        }

        return redirect()->route('attendance.quick', ['month' => $data['month']])->with('status', $message);
    }

    /** Rows that were not saved (each named), with the ones that were; followed by the page like any save. */
    private function refused(array $errors, int $saved, ?\App\Models\BackgroundTask $task = null)
    {
        $messages = collect($errors)->map(function ($messages) {
            return $messages[0];
        })->values();

        return response()->json([
            'message' => __('messages.attendance.quick_some_refused', ['count' => $messages->count(), 'saved' => $saved, 'errors' => $messages->implode(' ')]),
            'errors' => $errors,
            'some_refused' => true,
            'task' => optional($task)->toClient(),
        ], 422);
    }

    /** A Quick Attendance save of this month still running (one stuck for long does not block for ever). */
    private function savingNow(string $month): bool
    {
        return (bool) $this->backgroundTaskRepository->runningForMonth(\App\Models\BackgroundTask::TYPE_QUICK_ATTENDANCE, $month, 15);
    }

    private function month(Request $request): string
    {
        $month = (string) $request->input('month');

        return preg_match('/^\d{4}-\d{2}$/', $month) ? $month : Carbon::today()->format('Y-m');
    }
}
