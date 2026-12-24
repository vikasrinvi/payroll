<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Http\Requests\Attendance\AttendanceEntryRequest;
use App\Models\AttendanceEntry;
use App\Repositories\AttendanceRepository;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    use RendersAjax;

    private AttendanceRepository $attendance;
    private AttendanceService $attendanceService;

    private \App\Services\BackgroundTaskService $backgroundTaskService;

    public function __construct(AttendanceRepository $attendance, AttendanceService $attendanceService, \App\Services\BackgroundTaskService $backgroundTaskService)
    {
        $this->backgroundTaskService = $backgroundTaskService;
        $this->attendance = $attendance;
        $this->attendanceService = $attendanceService;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'attendance.index', $this->sheetData($request));
    }

    /** Takes the month's attendance back to not marked, for the picked categories; not where salary is transferred. */
    public function revertMonth(Request $request)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'cat' => ['nullable', 'array'],
            'back' => ['nullable', 'in:sheet,quick'],
        ]);
        $categories = array_values(array_filter(array_map('strval', $data['cat'] ?? []), 'strlen'));
        $monthName = Carbon::createFromFormat('Y-m', $data['month'])->format('M Y');
        $refresh = route(($data['back'] ?? 'sheet') === 'quick' ? 'attendance.quick' : 'attendance.index', ['month' => $data['month']]);

        $task = $this->backgroundTaskService->start($request->user(), \App\Models\BackgroundTask::TYPE_ATTENDANCE_REVERT,
            __('messages.tasks.label_attendance_revert', ['month' => $monthName]), \App\Jobs\RevertAttendanceMonthJob::class, [
                'month' => $data['month'],
                'categories' => $categories,
                'refresh' => $refresh,
            ]);
        if ($task->status === \App\Models\BackgroundTask::FAILED) {
            throw \Illuminate\Validation\ValidationException::withMessages(['month' => $task->message]);
        }
        if ($task->isFinished()) {
            return $request->ajax() ? response()->json(['message' => $task->message, 'reload' => true]) : redirect($refresh)->with('status', $task->message);
        }
        $message = __('messages.tasks.started', ['label' => $task->label]);

        return $request->ajax() ? response()->json(['message' => $message, 'task' => $task->toClient()]) : redirect($refresh)->with('status', $message);
    }

    public function bulkSave(Request $request)
    {
        // The sheet sends the changed rows as one JSON field (thousands of day boxes would pass PHP's
        // max_input_vars and be cut off); plain status[…] arrays still work.
        $sheet = json_decode((string) $request->input('sheet_json', ''), true);
        if (is_array($sheet)) {
            $request->merge(array_intersect_key($sheet, array_flip(['status', 'leave_type', 'leave_part'])));
        }
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'status' => ['nullable', 'array'],
            'leave_type' => ['nullable', 'array'],
            'leave_part' => ['nullable', 'array'],
            'leave_part.*.*' => ['nullable', 'in:full,first_half,second_half'],
        ]);
        if (empty($data['status'])) {
            return $this->saved($request, __('messages.attendance.sheet_nothing'));
        }

        // Saved in the background (many employees × days); the sheet is loaded again when it is done.
        $label = __('messages.tasks.label_attendance_sheet', ['month' => Carbon::createFromFormat('Y-m', $data['month'])->format('M Y')]);
        $task = $this->backgroundTaskService->start($request->user(), \App\Models\BackgroundTask::TYPE_ATTENDANCE_SHEET,
            $label, \App\Jobs\SaveAttendanceSheetJob::class, [
                'month' => $data['month'],
                'status' => $data['status'],
                'leave_type' => $data['leave_type'] ?? [],
                'leave_part' => $data['leave_part'] ?? [],
                'refresh' => route('attendance.index', ['month' => $data['month']]),
            ]);
        if ($task->status === \App\Models\BackgroundTask::FAILED) {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => $task->message]);
        }
        $message = $task->isFinished() ? $task->message : __('messages.tasks.started', ['label' => $label]);

        if ($request->ajax()) {
            return response()->json($task->isFinished()
                ? ['message' => $message, 'html' => view('attendance.index', $this->sheetData($request))->render()]
                : ['message' => $message, 'task' => $task->toClient()]);
        }

        return redirect()->route('attendance.index', ['month' => $data['month']])->with('status', $message);
    }

    public function store(AttendanceEntryRequest $request)
    {
        $this->attendanceService->createAttendance($request->validated());

        return $this->saved($request, __('messages.attendance.saved'));
    }

    public function update(AttendanceEntryRequest $request, AttendanceEntry $attendance)
    {
        $this->attendanceService->updateAttendance($attendance, $request->validated());

        return $this->saved($request, __('messages.attendance.updated'));
    }

    public function destroy(Request $request, AttendanceEntry $attendance)
    {
        $this->attendanceService->deleteAttendance($attendance);

        return $this->saved($request, __('messages.attendance.removed'));
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('attendance.index', $this->sheetData($request))->render(),
            ]);
        }

        return redirect()->route('attendance.index')->with('status', $message);
    }

    private function sheetData(?Request $request = null): array
    {
        $tableConfig = config('payroll.tables.attendance');
        $tableConfig['columns'] = config('payroll_columns.' . $tableConfig['columns_key'], []);
        $selectedMonth = optional($request)->input('month') ?: Carbon::today()->format('Y-m');
        $sheet = $this->attendance->monthlySheetData($selectedMonth);

        return $sheet + [
            'tableConfig' => $tableConfig,
            'formFields' => config('payroll.forms.attendance'),
            'weeklyOffLabel' => config('payroll.payroll_rules.weekly_off_label', 'Sunday'),
        ];
    }
}
