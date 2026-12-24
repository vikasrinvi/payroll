<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Http\Requests\Attendance\LeaveRequestRequest;
use App\Http\Requests\Attendance\LeaveTypeRequest;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Repositories\AttendanceRepository;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeaveController extends Controller
{
    use RendersAjax;

    private AttendanceRepository $attendance;
    private AttendanceService $attendanceService;

    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(AttendanceRepository $attendance, AttendanceService $attendanceService, \App\Tables\TableRegistry $tableRegistry)
    {
        $this->tableRegistry = $tableRegistry;
        $this->attendance = $attendance;
        $this->attendanceService = $attendanceService;
    }

    public function index(Request $request)
    {
        return $this->applied($request);
    }

    public function apply(Request $request)
    {
        return $this->renderPage($request, 'attendance.leaves', $this->sheetData('apply'));
    }

    public function applied(Request $request)
    {
        return $this->renderPage($request, 'attendance.leaves', $this->sheetData('applied'));
    }

    /** Extra leave / Comp Off: days given to one employee on top of the yearly quota. */
    public function extra(Request $request)
    {
        return $this->renderPage($request, 'attendance.leave-extra', $this->extraData($request));
    }

    public function storeExtra(Request $request)
    {
        $paidTypes = $this->extraLeaveTypes()->pluck('id')->all();
        $data = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'leave_type_id' => ['required', Rule::in($paidTypes)],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'days' => ['required', 'numeric', 'between:-365,365', 'not_in:0'],
            'reason' => ['required', 'string', 'max:200'],
        ], [
            'leave_type_id.in' => __('messages.leave.extra_type'),
            'days.not_in' => __('messages.leave.extra_zero'),
        ]);

        $this->attendance->grantExtraLeave($data);
        $type = $this->extraLeaveTypes()->firstWhere('id', (int) $data['leave_type_id']);
        $message = __((float) $data['days'] > 0 ? 'messages.leave.extra_given' : 'messages.leave.extra_taken', [
            'days' => abs((float) $data['days']) + 0,
            'leave' => optional($type)->code,
            'name' => optional($this->attendance->findEmployee((int) $data['employee_id']))->name,
        ]);

        return $this->extraSaved($request, $message, ['employee' => $data['employee_id'], 'year' => $data['year']]);
    }

    public function destroyExtra(Request $request, LeaveAdjustment $leaveAdjustment)
    {
        $filters = ['employee' => $leaveAdjustment->employee_id, 'year' => $leaveAdjustment->year];
        $this->attendance->removeExtraLeave($leaveAdjustment);

        return $this->extraSaved($request, __('messages.leave.extra_removed'), $filters);
    }

    private function extraSaved(Request $request, string $message, array $filters)
    {
        $request->merge($filters);
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('attendance.leave-extra', $this->extraData($request))->render(),
            ]);
        }

        return redirect()->route('leaves.extra', $filters)->with('status', $message);
    }

    private function extraLeaveTypes()
    {
        return $this->attendance->orderedLeaveTypes()->filter(function (LeaveType $type) {
            return $type->is_paid && strtoupper((string) $type->code) !== LeaveType::LOSS_OF_PAY;
        })->values();
    }

    private function extraData(Request $request): array
    {
        $year = (int) $request->input('year') ?: (int) now()->year;
        $year = $year >= 2000 && $year <= 2100 ? $year : (int) now()->year;
        $employee = $request->input('employee') ? $this->attendance->findEmployee((int) $request->input('employee')) : null;

        $perPage = \App\Support\PerPage::resolve($request->input('per_page'));

        return [
            'year' => $year,
            'employee' => $employee,
            'perPage' => $perPage,
            'employees' => $this->attendance->employeesForSelect(),
            'leaveTypes' => $this->extraLeaveTypes(),
            'balances' => $employee ? $this->attendance->leaveBalancesForEmployee($employee, $year) : collect(),
            'grants' => $this->attendance->extraLeaveGrants($year, $employee, $perPage),
        ];
    }

    public function storeType(LeaveTypeRequest $request)
    {
        $this->attendanceService->createLeaveType($request->validated());

        return $this->saved($request, __('messages.leave.type_saved'));
    }

    public function updateType(LeaveTypeRequest $request, LeaveType $leaveType)
    {
        $this->attendanceService->updateLeaveType($leaveType, $request->validated());

        return $this->saved($request, __('messages.leave.type_updated'));
    }

    public function destroyType(Request $request, LeaveType $leaveType)
    {
        $this->attendanceService->deactivateLeaveType($leaveType);

        return $this->saved($request, __('messages.leave.type_inactive'));
    }

    public function storeRequest(LeaveRequestRequest $request)
    {
        $this->attendanceService->createLeaveRequest($request->validated());

        return $this->saved($request, __('messages.leave.request_saved'));
    }

    public function updateRequest(LeaveRequestRequest $request, LeaveRequest $leaveRequest)
    {
        $this->attendanceService->updateLeaveRequest($leaveRequest, $request->validated());

        return $this->saved($request, __('messages.leave.request_updated'));
    }

    public function updateRequestStatus(Request $request, LeaveRequest $leaveRequest)
    {
        $data = $request->validate([
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::leaveStatusOptions())],
        ]);

        $this->attendanceService->updateLeaveRequestStatus($leaveRequest, (int) $data['status']);

        return $this->saved($request, __('messages.leave.status_updated'));
    }

    public function destroyRequest(Request $request, LeaveRequest $leaveRequest)
    {
        $this->attendanceService->deleteLeaveRequest($leaveRequest);

        return $this->saved($request, __('messages.leave.request_removed'));
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('attendance.leaves', $this->sheetData($request->routeIs('leaves.requests.store') ? 'applied' : 'applied'))->render(),
            ]);
        }

        return redirect()->route('leaves.applied')->with('status', $message);
    }

    private function sheetData(string $activeTab = 'applied'): array
    {
        $typeTableConfig = config('payroll.tables.leave_types');
        $typeTableConfig['columns'] = config('payroll_columns.' . $typeTableConfig['columns_key'], []);
        $requestTableConfig = config('payroll.tables.leave_requests');
        $requestTableConfig['columns'] = config('payroll_columns.' . $requestTableConfig['columns_key'], []);
        $tables = $this->tableRegistry;
        $applied = $activeTab === 'applied';

        return [
            'leaveTypes' => $this->attendance->leaveTypesForSheet(),
            // Lists are loaded page by page from the database, only on the "Applied" tab.
            'leaveRequestsTable' => $applied ? $tables->render('leave_requests', request()) : null,
            'leaveTypesTable' => $applied ? $tables->render('leave_types', request()) : null,
            'employees' => $this->attendance->employeesForSelect(),
            'leaveTypeOptions' => $this->attendance->leaveTypesForSelect(),
            'activeTab' => $activeTab,
            'typeTableConfig' => $typeTableConfig,
            'requestTableConfig' => $requestTableConfig,
            'typeFormFields' => config('payroll.forms.leave_type'),
            'requestFormFields' => config('payroll.forms.leave_request'),
        ];
    }
}
