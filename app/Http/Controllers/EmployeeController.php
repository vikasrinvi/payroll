<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Http\Requests\Employees\CreateEmployeeLoginRequest;
use App\Http\Requests\Employees\StoreEmployeeRequest;
use App\Http\Requests\Employees\UpdateEmployeeRequest;
use App\Models\Employee;
use App\Repositories\EmployeeRepository;
use App\Repositories\StatutoryPayrollRuleRepository;
use App\Services\EmployeeService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    use RendersAjax;

    private EmployeeRepository $employees;
    private EmployeeService $employeeService;
    private StatutoryPayrollRuleRepository $statutoryRules;

    private \App\Repositories\RbacRepository $rbacRepository;
    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(
        EmployeeRepository $employees,
        EmployeeService $employeeService,
        StatutoryPayrollRuleRepository $statutoryRules,
        \App\Repositories\RbacRepository $rbacRepository,
        \App\Tables\TableRegistry $tableRegistry
    ) {
        $this->rbacRepository = $rbacRepository;
        $this->tableRegistry = $tableRegistry;
        $this->employees = $employees;
        $this->employeeService = $employeeService;
        $this->statutoryRules = $statutoryRules;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'employees.index', $this->sheetData());
    }

    public function store(StoreEmployeeRequest $request)
    {
        $this->employeeService->create($request->validated());

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.employee.saved'),
                'html' => view('employees.index', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route('employees.index')->with('status', __('messages.employee.saved'));
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee)
    {
        $this->employeeService->update($employee, $request->validated());

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.employee.updated'),
                'html' => view('employees.index', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route('employees.index')->with('status', __('messages.employee.updated'));
    }

    public function createLogin(CreateEmployeeLoginRequest $request, Employee $employee)
    {
        $this->employeeService->createLogin($employee, $request->validated());

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.employee.login_saved'),
                'html' => view('employees.index', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route('employees.index')->with('status', __('messages.employee.login_saved'));
    }

    public function history(Request $request, Employee $employee)
    {
        $selectedMonth = $request->input('month') ?: Carbon::today()->format('Y-m');

        return $this->renderPage($request, 'employees.history', $this->employeeService->historyData($employee, $selectedMonth));
    }

    public function destroy(Request $request, Employee $employee)
    {
        $this->employeeService->markSeparated($employee);

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.employee.separated'),
                'html' => view('employees.index', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route('employees.index')->with('status', __('messages.employee.separated'));
    }

    /**
     * Employees → tick rows → Delete ticked. Only employees with no history are deleted (kept in the
     * database as deleted; their code can be used again): one with a salary, loan, Full & Final or
     * login is left as it is and named, to be marked Separated instead.
     */
    public function bulkDestroy(Request $request)
    {
        $ids = collect($request->input('ids', []))->map(function ($id) {
            return (int) $id;
        })->filter()->unique()->values()->all();
        // "Tick all that match": every employee the list's search / filters find (e.g. one department).
        if (! $ids && $request->boolean('all_matching')) {
            parse_str((string) $request->input('table'), $input);
            $table = $this->tableRegistry->make('employees');
            $ids = $table->filteredQuery($table->state(is_array($input) ? $input : []))->pluck('employees.id')->map(function ($id) {
                return (int) $id;
            })->all();
        }
        if (! $ids) {
            throw \Illuminate\Validation\ValidationException::withMessages(['ids' => __('messages.employee.bulk_none')]);
        }

        // Each deleted employee is written to the Activity Log by the model events.
        $result = $this->employeeService->bulkDelete($ids);
        $kept = $result['kept'];
        $message = trim(__('messages.employee.bulk_deleted', ['count' => $result['deleted']])
            . ($kept ? ' ' . __('messages.employee.bulk_kept', ['names' => implode(', ', array_slice($kept, 0, 10)) . (count($kept) > 10 ? ' …' : '')]) : ''));

        if ($request->ajax()) {
            return response()->json(['message' => $message, 'html' => view('employees.index', $this->sheetData())->render()]);
        }

        return redirect()->route('employees.index')->with('status', $message);
    }

    private function sheetData(): array
    {
        $tableConfig = config('payroll.tables.employees');
        $tableConfig['columns'] = config('payroll_columns.' . $tableConfig['columns_key'], []);

        return [
            'employeesTable' => $this->tableRegistry->render('employees', request()),
            'departments' => $this->employees->departmentsForSelect(),
            'designations' => $this->employees->designationsForSelect(),
            'grades' => $this->employees->gradesForSelect(),
            'pfRules' => $this->employees->pfRulesForSelect(),
            'esicOptions' => $this->esicOptions(),
            // '' (= company default) is the select's own empty option.
            'weeklyOff' => array_slice(\App\Support\WeeklyOff::options(), 1, null, true),
            'employeeCategories' => $this->employees->categoriesForSelect(),
            'reportingTo' => $this->employees->reportingToOptions(),
            // Create Login: the roles this user may give; the popup shows only the employee's category's.
            'loginRoles' => $this->rbacRepository->activeRoles(request()->user()),
            'tableConfig' => $tableConfig,
            'formFields' => $this->employeeFormFields(),
        ];
    }

    /** Employee form, with the current default PF type and Employee Category pre-selected for a new employee. */
    private function employeeFormFields(): array
    {
        $defaultPf = $this->employees->defaultPfRuleId();
        $defaultCategory = \App\Support\CategoryFilter::defaultKey();

        return array_map(function (array $field) use ($defaultPf, $defaultCategory) {
            if (($field['name'] ?? null) === 'pf_rule_id') {
                $field['default'] = $defaultPf;
            }
            if (($field['name'] ?? null) === 'employee_category_id') {
                $field['default'] = $defaultCategory;
            }

            return $field;
        }, config('payroll.forms.employee'));
    }

    /** "Yes – 0.75% employee + 3.25% company (wage ₹21,000 or less at the start of the Apr / Oct period)" / "No ESIC" */
    private function esicOptions(): array
    {
        $rule = $this->statutoryRules->latestActiveEsicRule();
        $yes = $rule
            ? 'Yes – ' . round((float) $rule->employee_rate * 100, 2) . '% employee + ' . round((float) $rule->employer_rate * 100, 2) . '% company (wage ₹' . number_format((float) $rule->wage_ceiling, 0) . ' or less at the start of the Apr / Oct period)'
            : 'Yes';

        return [1 => $yes, 0 => 'No ESIC'];
    }
}
