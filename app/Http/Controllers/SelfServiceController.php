<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Repositories\SelfServiceRepository;
use App\Services\AttendanceService;
use App\Support\PayrollConstants;
use Illuminate\Http\Request;

class SelfServiceController extends Controller
{
    use RendersAjax;

    private SelfServiceRepository $selfService;
    private AttendanceService $attendanceService;

    private \App\Repositories\AttendanceRepository $attendanceRepository;

    public function __construct(
        SelfServiceRepository $selfService,
        AttendanceService $attendanceService,
        \App\Repositories\AttendanceRepository $attendanceRepository
    ) {
        $this->attendanceRepository = $attendanceRepository;
        $this->selfService = $selfService;
        $this->attendanceService = $attendanceService;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'self-service.index', $this->pageData($request));
    }

    public function applyLeave(Request $request)
    {
        $employee = $request->user()->employee;

        if (! $employee) {
            if ($request->ajax()) {
                return response()->json([
                    'message' => __('messages.self_service.no_profile'),
                ], 422);
            }

            return redirect()->route('self-service.index')
                ->withErrors(['employee' => __('messages.self_service.no_profile')]);
        }

        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'message_subject' => ['required', 'string', 'max:180'],
            'message_body' => ['required', 'string', 'max:3000'],
            'notify_user_ids' => ['nullable', 'array'],
            'notify_user_ids.*' => ['exists:users,id'],
        ]);

        $attendance = $this->attendanceRepository;
        $overlap = $attendance->overlappingLeaveRequest($employee->id, $data['start_date'], $data['end_date']);
        if ($overlap) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'start_date' => __('messages.leave.overlap_self', [
                    'from' => $overlap->start_date->format('d M Y'),
                    'to' => $overlap->end_date->format('d M Y'),
                ]),
            ]);
        }
        if ($attendance->countLeaveDays($data['start_date'], $data['end_date'], $employee->id) <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'start_date' => __('messages.leave.only_offs'),
            ]);
        }

        $data['employee_id'] = $employee->id;
        $data['status'] = PayrollConstants::LEAVE_PENDING;
        $data['notify_user_ids'] = array_values($data['notify_user_ids'] ?? []);

        $this->attendanceService->createLeaveRequest($data);

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.self_service.leave_submitted'),
                'html' => view('self-service.index', $this->pageData($request))->render(),
            ]);
        }

        return redirect()->route('self-service.index')->with('status', __('messages.self_service.leave_submitted'));
    }

    public function logToday(Request $request)
    {
        $employee = $request->user()->employee;

        if (! $employee) {
            return $this->selfServiceError($request, __('messages.self_service.no_profile'));
        }

        $result = $this->selfService->logToday($employee);
        $message = $result['message'];

        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('self-service.index', $this->pageData($request))->render(),
            ]);
        }

        return redirect()->route('self-service.index')->with('status', $message);
    }

    private function pageData(Request $request): array
    {
        return $this->selfService->pageData(
            $request->user()->employee,
            $request->user()->id,
            $request->input('month')
        );
    }

    private function selfServiceError(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json(['message' => $message], 422);
        }

        return redirect()->route('self-service.index')->withErrors(['employee' => $message]);
    }
}
