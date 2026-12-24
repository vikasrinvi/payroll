<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Models\Employee;
use App\Repositories\EmployeeRepository;
use App\Services\EmployeeService;
use App\Support\PayrollConstants;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Quick Employee: every working employee in one sheet, one column per main field (code, name,
 * department, category, PF / ESIC numbers, bank…), with empty rows to add new employees. Each
 * changed or new row is checked exactly like the Employee form (same rules, same messages) and
 * all rows are saved together, or none when any row is wrong.
 */
class QuickEmployeeController extends Controller
{
    use RendersAjax;

    /** Columns of the sheet: field => [heading, kind, group]; kinds: text, date, select:<options>. */
    public const COLUMNS = [
        'serial_no' => ['Sr. No.', 'number', 'basic'],
        'employee_code' => ['Code', 'text', 'basic'],
        'name' => ['Name', 'text', 'basic'],
        'father_name' => ["Father's Name", 'text', 'basic'],
        'designation' => ['Designation', 'select:designations', 'basic'],
        'department_id' => ['Department', 'select:departments', 'basic'],
        'employee_category_id' => ['Category', 'select:categories', 'basic'],
        'grade_id' => ['Grade', 'select:grades', 'basic'],
        'joining_date' => ['Joining Date', 'date', 'basic'],
        'gender' => ['Gender', 'select:genders', 'personal'],
        'date_of_birth' => ['Date of Birth', 'date', 'personal'],
        'mobile' => ['Mobile', 'text', 'personal'],
        'email' => ['Email', 'text', 'personal'],
        'aadhaar_number' => ['Aadhaar', 'text', 'personal'],
        'pf_rule_id' => ['PF', 'select:pf_rules', 'statutory'],
        'uan_number' => ['UAN', 'text', 'statutory'],
        'pf_member_id' => ['PF Member ID', 'text', 'statutory'],
        'esic_applicable' => ['ESIC', 'select:esic', 'statutory'],
        'esic_ip_number' => ['ESIC IP No.', 'text', 'statutory'],
        'pan_number' => ['PAN', 'text', 'statutory'],
        'bank_name' => ['Bank Name', 'text', 'bank'],
        'bank_account_number' => ['Account No.', 'text', 'bank'],
        'bank_ifsc' => ['IFSC', 'text', 'bank'],
        'payment_mode' => ['Paid By', 'select:payment_modes', 'bank'],
    ];

    public const GROUPS = ['basic' => 'Basic details', 'personal' => 'Personal', 'statutory' => 'PF, ESIC & PAN', 'bank' => 'Bank'];

    private EmployeeRepository $employees;

    private EmployeeService $employeeService;

    private \App\Services\BackgroundTaskService $backgroundTaskService;
    private \App\Services\QuickEmployeeSaver $quickEmployeeSaver;

    public function __construct(EmployeeRepository $employees, EmployeeService $employeeService, \App\Services\BackgroundTaskService $backgroundTaskService, \App\Services\QuickEmployeeSaver $quickEmployeeSaver)
    {
        $this->backgroundTaskService = $backgroundTaskService;
        $this->quickEmployeeSaver = $quickEmployeeSaver;
        $this->employees = $employees;
        $this->employeeService = $employeeService;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'employees.quick', $this->sheet());
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            // Changed / new rows only, as one JSON field (hundreds of employees never hit max_input_vars):
            // {employee id or "new-N": {field: value}}
            'rows_json' => ['required', 'json'],
        ]);
        $rows = (array) json_decode($data['rows_json'], true);
        if (! $rows) {
            return $this->saved($request, __('messages.employee.quick_nothing'));
        }

        // Saved in the background (each row is checked like the Employee form); the sheet is loaded
        // again when it is done. A wrong row: nothing is saved and the task says which row.
        $label = __('messages.tasks.label_quick_employee', ['count' => count($rows)]);
        $task = $this->backgroundTaskService->start($request->user(), \App\Models\BackgroundTask::TYPE_QUICK_EMPLOYEE,
            $label, \App\Jobs\QuickEmployeeSaveJob::class, ['rows' => $rows, 'refresh' => route('employees.quick')]);
        if ($task->status === \App\Models\BackgroundTask::FAILED) {
            throw ValidationException::withMessages(['rows_json' => $task->message]);
        }
        if ($task->isFinished()) {
            return $this->saved($request, $task->message);
        }
        if ($request->ajax()) {
            return response()->json(['message' => __('messages.tasks.started', ['label' => $label]), 'task' => $task->toClient()]);
        }

        return redirect()->route('employees.quick')->with('status', __('messages.tasks.started', ['label' => $label]));
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json(['message' => $message, 'html' => view('employees.quick', $this->sheet())->render()]);
        }

        return redirect()->route('employees.quick')->with('status', $message);
    }

    private function sheet(): array
    {
        $employees = $this->employees->workingInSerialOrder();

        return [
            'columns' => self::COLUMNS,
            'groups' => self::GROUPS,
            'employees' => $employees,
            'newRecord' => $this->quickEmployeeSaver->newRecord(),
            'options' => [
                'designations' => $this->employees->designationsForSelect(),
                'departments' => $this->employees->departmentsForSelect(),
                'categories' => $this->employees->categoriesForSelect(),
                'grades' => $this->employees->gradesForSelect(),
                'genders' => PayrollConstants::genderOptions(),
                'pf_rules' => $this->employees->pfRulesForSelect(),
                'esic' => [1 => 'Yes', 0 => 'No'],
                'payment_modes' => PayrollConstants::paymentModeOptions(),
            ],
            'categories' => \App\Support\CategoryFilter::options(),
        ];
    }
}
