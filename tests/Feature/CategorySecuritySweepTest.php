<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\BackgroundTask;
use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\EmployeeLoan;
use App\Models\EmployeeSalaryRate;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalaryAdjustment;
use App\Models\User;
use App\Support\CategoryAccess;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every page and every action, tried by a Field Staff user who has every permission a category role can have,
 * against the records of another category (HQ): nothing of HQ may show, change or go away, and nothing breaks.
 */
class CategorySecuritySweepTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    /** Text only HQ's records have: never in anything the Field Staff user gets. */
    private const MARKERS = ['Zeta Hqworker', '97302', '998877665544', '100200300400'];

    private EmployeeCategory $field;
    private EmployeeCategory $hq;
    private Employee $fieldEmployee;
    private Employee $hqEmployee;
    private array $hqRecords = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10));
        $this->actingAs($this->admin());
        $this->field = EmployeeCategory::firstOrCreate(['name' => 'Field Staff'], ['code' => 'FS', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->hq = EmployeeCategory::firstOrCreate(['name' => 'HQ Staff'], ['code' => 'HQ', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->fieldEmployee = $this->paidEmployee('97301', 'Field Sweeper', $this->field, []);
        $this->hqEmployee = $this->paidEmployee('97302', 'Zeta Hqworker', $this->hq, ['bank_account_number' => '998877665544', 'uan_number' => '100200300400',
            'email' => 'zeta.hq@payroll.local']);
        $this->hqRecords = $this->hqRecords();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    private function paidEmployee(string $code, string $name, EmployeeCategory $category, array $extra): Employee
    {
        $employee = Employee::create($extra + ['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => $name,
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $category->id]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();

        return $employee;
    }

    /** One record of each kind for the HQ employee (made as the Internal admin). */
    private function hqRecords(): array
    {
        $leaveType = LeaveType::where('is_paid', true)->first() ?: LeaveType::first();
        $salary = PayrollEmployee::where('employee_id', $this->hqEmployee->id)->firstOrFail();
        $hqRole = $this->role($this->hq, 'HQ Admin', ['dashboard.view']);
        $hqUser = User::create(['name' => 'HQ Login', 'email' => 'hq.sweep@payroll.local', 'password' => bcrypt('secret-pass')]);
        $hqUser->roles()->sync([$hqRole->id]);

        return [
            'employee' => $this->hqEmployee,
            'payrollEmployee' => $salary,
            'attendance' => AttendanceEntry::where('employee_id', $this->hqEmployee->id)->firstOrFail(),
            'salaryRate' => EmployeeSalaryRate::where('employee_id', $this->hqEmployee->id)->firstOrFail(),
            'leaveRequest' => LeaveRequest::create(['employee_id' => $this->hqEmployee->id, 'leave_type_id' => $leaveType->id,
                'start_date' => '2025-09-10', 'end_date' => '2025-09-10', 'days' => 1, 'reason' => 'HQ leave',
                'status' => PayrollConstants::LEAVE_PENDING]),
            'loan' => EmployeeLoan::create(['employee_id' => $this->hqEmployee->id, 'loan_type' => 'advance', 'amount' => 5000, 'emi_amount' => 1000,
                'start_month' => '2025-10', 'given_on' => '2025-09-01', 'status' => 1]),
            'leaveAdjustment' => LeaveAdjustment::create(['employee_id' => $this->hqEmployee->id, 'leave_type_id' => $leaveType->id, 'year' => 2025,
                'days' => 1, 'reason' => 'HQ extra', 'granted_on' => '2025-09-01']),
            'salaryAdjustment' => SalaryAdjustment::create(['employee_id' => $this->hqEmployee->id, 'from_month' => '2025-07', 'apply_month' => '2025-09',
                'amount' => 500, 'reason' => 'HQ arrear']),
            'holiday' => app(\App\Repositories\AttendanceRepository::class)->createHoliday(['holiday_date' => '2025-09-25', 'name' => 'HQ Only Day',
                'type' => 'company', 'status' => 1, 'categories' => [$this->hq->id]]),
            'user' => $hqUser,
            'role' => $hqRole,
            'task' => BackgroundTask::create(['user_id' => $hqUser->id, 'type' => BackgroundTask::TYPE_PAYROLL_CALCULATE, 'label' => 'HQ task',
                'status' => BackgroundTask::DONE, 'progress' => 100, 'payload' => [], 'file_path' => 'tasks/hq.csv', 'file_name' => 'hq.csv']),
        ];
    }

    private function role(EmployeeCategory $category, string $name, array $codes): Role
    {
        $this->actingAs($this->admin());
        $this->post(route('rbac.roles.store'), [
            'code' => strtolower(str_replace(' ', '_', $name)), 'name' => $name, 'status' => 1, 'group' => (string) $category->id,
            'permissions' => Permission::whereIn('code', $codes)->pluck('id')->all(),
        ])->assertSessionHasNoErrors();

        return Role::where('employee_category_id', $category->id)->where('name', $name)->firstOrFail();
    }

    /** A Field Staff user with every permission a category role may have. */
    private function fieldSuperUser(): User
    {
        $codes = Permission::where('code', '!=', '*')->whereNotIn('code', CategoryAccess::INTERNAL_ONLY)->pluck('code')->all();
        $role = $this->role($this->field, 'Field Boss', $codes);
        $user = User::create(['name' => 'Field Boss', 'email' => 'field.boss@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->actingAs($user);

        return $user;
    }

    private function assertNoHqData(string $content, string $where): void
    {
        foreach (self::MARKERS as $marker) {
            $this->assertStringNotContainsString($marker, $content, $where . ' shows HQ data (' . $marker . ')');
        }
    }

    public function test_every_page_and_list_shows_only_the_users_category(): void
    {
        $this->fieldSuperUser();
        $skip = '/(logout|login|password|\.pdf|print|download|export|bank-file|ecr|imports\.|tasks\.file|code-check|self-service\.punch)/';
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! in_array('GET', $route->methods(), true) || strpos($route->uri(), '{') !== false || $name === '' || preg_match($skip, $name)
                || ! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            $response = $this->get('/' . ltrim($route->uri(), '/') . '?month=2025-07&period_month=2025-07');
            $this->assertLessThan(500, $response->status(), $name . ' failed: ' . substr(strip_tags((string) $response->getContent()), 0, 300));
            $this->assertNoHqData((string) $response->getContent(), $name);
            $checked++;
        }
        $this->assertGreaterThan(30, $checked);

        foreach (array_keys((new \ReflectionClassConstant(\App\Tables\TableRegistry::class, 'TABLES'))->getValue()) as $table) {
            $response = $this->getJson(route('tables.rows', $table) . '?search=&per_page=500', self::AJAX);
            $this->assertLessThan(500, $response->status(), 'table ' . $table);
            $this->assertNoHqData((string) $response->getContent(), 'table ' . $table);
        }

        $engine = app(\App\Reports\ReportEngine::class);
        foreach (array_keys($engine->datasets()) as $dataset) {
            $response = $this->getJson(route('payroll-reports.preview', ['dataset' => $dataset, 'month_from' => '2025-07', 'month_to' => '2025-09']), self::AJAX);
            $this->assertLessThan(500, $response->status(), 'report ' . $dataset . ': ' . substr((string) $response->getContent(), 0, 300));
            $this->assertNoHqData((string) $response->getContent(), 'report ' . $dataset);
        }

        // The salary run is shared by every category: its files hold only the user's category.
        $run = PayrollEmployee::where('employee_id', $this->fieldEmployee->id)->firstOrFail()->run;
        foreach (['payroll.runs.show', 'payroll.runs.bank-file', 'payroll.runs.ecr'] as $name) {
            $response = $this->get(route($name, $run));
            $this->assertLessThan(500, $response->baseResponse->getStatusCode(), $name);
            $content = $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse
                || $response->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? $this->downloaded($response) : (string) $response->getContent();
            $this->assertNoHqData($content, $name);
        }
    }

    public function test_no_action_reaches_another_categorys_records(): void
    {
        $this->fieldSuperUser();
        $before = $this->snapshot();
        $tried = 0;
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            preg_match_all('/\{(\w+)\??\}/', $route->uri(), $params);
            $params = $params[1];
            if (! $params || $name === '' || ! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            $values = [];
            foreach ($params as $param) {
                if (! isset($this->hqRecords[$param])) {
                    continue 2; // a company-wide master or a table key: not one category's record
                }
                $values[$param] = $this->hqRecords[$param]->getKey();
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->json($method, route($name, $values), ['name' => 'Taken over', 'status' => 1, 'role_id' => $this->hqRecords['role']->id,
                    'roles' => [$this->hqRecords['role']->id], 'period_month' => '2025-07', 'password' => 'secret-pass'], self::AJAX);
                $this->assertContains($response->status(), [403, 404], "$method $name reached HQ's record (" . $response->status() . '): '
                    . substr((string) $response->getContent(), 0, 300));
                $tried++;
            }
        }
        $this->assertGreaterThan(40, $tried);
        $this->assertSame($before, $this->snapshot(), 'HQ records unchanged');
    }

    public function test_shared_masters_are_only_changed_by_internal_users(): void
    {
        $user = $this->fieldSuperUser();
        foreach (CategoryAccess::INTERNAL_ONLY as $code) {
            $this->assertFalse($user->canAccess($code), $code . ' must stay Internal-only');
        }
        // Even past the routes: the models refuse.
        foreach ([
            function () { \App\Models\Department::create(['company_id' => $this->fieldEmployee->company_id, 'code' => 'SWP', 'name' => 'Sweep Dept', 'status' => 1]); },
            function () { LeaveType::firstOrFail()->update(['name' => 'Renamed by Field']); },
            function () { \App\Models\SalaryHead::firstOrFail()->update(['name' => 'Renamed by Field']); },
            function () { EmployeeCategory::findOrFail($this->hq->id)->update(['name' => 'Renamed by Field']); },
        ] as $change) {
            try {
                $change();
                $this->fail('A category user changed a shared master');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
        // The leave type list (leaves.manage is theirs) shows no Add / Edit / Remove.
        $config = app(\App\Tables\TableRegistry::class)->make('leave_types')->config();
        $this->assertFalse($config['features']['add']);
        $this->assertFalse($config['features']['actions']);
    }

    public function test_internal_user_still_sees_and_changes_every_category(): void
    {
        $this->actingAs($this->admin());
        $html = $this->getJson(route('tables.rows', 'employees') . '?search=973&f_category[]=', self::AJAX)->assertOk()->json('html');
        $this->assertStringContainsString('Zeta Hqworker', $html);
        $this->assertStringContainsString('Field Sweeper', $html);
        $this->get(route('employees.history', $this->hqEmployee))->assertOk();
        \App\Models\Department::create(['company_id' => $this->fieldEmployee->company_id, 'code' => 'SWI', 'name' => 'Internal Dept', 'status' => 1]);
        $this->assertDatabaseHas('departments', ['code' => 'SWI']);
    }

    /** What the HQ records look like now (to prove nothing changed). */
    private function snapshot(): array
    {
        return collect($this->hqRecords)->map(function ($record) {
            $fresh = $record->newQueryWithoutScopes()->whereKey($record->getKey())->first();

            return $fresh ? collect($fresh->getAttributes())->except(['updated_at'])->all() : null;
        })->all();
    }
}
