<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\PayrollEmployee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\CategoryAccess;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Category-wise roles: each Employee Category has its own roles (Field Staff → Admin…) whose users see and
 * change only that category's employees; Internal roles (Super Admin…) see every category.
 */
class CategoryRbacTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private EmployeeCategory $field;
    private EmployeeCategory $office;
    private Employee $fieldEmployee;
    private Employee $officeEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10));
        $this->actingAs($this->admin());
        $this->field = EmployeeCategory::firstOrCreate(['name' => 'Field Staff'], ['code' => 'FS', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->office = EmployeeCategory::firstOrCreate(['name' => 'Office Staff'], ['code' => 'OP', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->fieldEmployee = $this->paidEmployee('91001', 'Field Ramesh', $this->field);
        $this->officeEmployee = $this->paidEmployee('91002', 'Office Suresh', $this->office);
    }

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    private function paidEmployee(string $code, string $name, EmployeeCategory $category): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => $name,
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $category->id]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();

        return $employee;
    }

    /** A Field Staff role made by Super Admin on Roles & Permissions, and a user with it. */
    private function fieldUser(array $codes): User
    {
        $this->actingAs($this->admin());
        $this->post(route('rbac.roles.store'), [
            'code' => 'admin', 'name' => 'Admin', 'status' => 1, 'group' => (string) $this->field->id,
            'permissions' => Permission::whereIn('code', $codes)->pluck('id')->all(),
        ])->assertSessionHasNoErrors();
        $role = Role::where('employee_category_id', $this->field->id)->where('name', 'Admin')->firstOrFail();
        $user = User::create(['name' => 'Field Admin', 'email' => 'field.admin@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->actingAs($user);

        return $user;
    }

    public function test_super_admin_sees_every_category(): void
    {
        $this->assertNull($this->admin()->categoryLimit());
        $this->assertTrue($this->admin()->isInternal());
        $this->assertFalse(CategoryAccess::limited());
        $this->assertTrue(Employee::whereKey([$this->fieldEmployee->id, $this->officeEmployee->id])->count() === 2);
        $this->get(route('employees.history', $this->officeEmployee))->assertOk();
        $this->assertTrue($this->admin()->canAccess('payroll_reports.sql'));
    }

    public function test_category_role_sees_and_changes_only_its_category(): void
    {
        $user = $this->fieldUser(['dashboard.view', 'employees.view', 'employees.update', 'payroll.view', 'payslips.view',
            'payroll_reports.view', 'payroll_reports.sql', 'activity_log.view']);
        $role = $user->roles->first();
        $this->assertSame('fs_admin', $role->code, 'A category role code starts with the category code');
        $this->assertSame($this->field->id, $user->categoryLimit());

        // Lists and models: their category only.
        $this->assertSame([$this->fieldEmployee->id], Employee::whereKey([$this->fieldEmployee->id, $this->officeEmployee->id])->pluck('id')->all());
        $this->assertSame([$this->fieldEmployee->id], PayrollEmployee::whereIn('employee_id', [$this->fieldEmployee->id, $this->officeEmployee->id])->pluck('employee_id')->all());
        $rows = $this->getJson(route('tables.rows', 'employees') . '?search=9100&cat[]=')->assertOk()->json('html');
        $this->assertStringContainsString('Field Ramesh', $rows);
        $this->assertStringNotContainsString('Office Suresh', $rows);
        $slips = $this->getJson(route('tables.rows', 'payslips') . '?search=9100')->assertOk()->json('html');
        $this->assertStringContainsString('Field Ramesh', $slips);
        $this->assertStringNotContainsString('Office Suresh', $slips);
        $this->assertSame([(string) $this->field->id], array_map('strval', array_keys(\App\Support\CategoryFilter::options())));
        $this->assertSame((string) $this->field->id, \App\Support\CategoryFilter::defaultKey());
        $csv = $this->downloaded($this->get(route('tables.export', 'employees') . '?search=9100&cat[]='));
        $this->assertStringContainsString('Field Ramesh', $csv, 'Exports too');
        $this->assertStringNotContainsString('Office Suresh', $csv);

        // Another category's employee: not found; changes refused even past the routes.
        $this->get(route('employees.history', $this->fieldEmployee))->assertOk();
        $this->get(route('employees.history', $this->officeEmployee))->assertNotFound();
        $this->put(route('employees.update', $this->officeEmployee), ['name' => 'X'])->assertNotFound();
        try {
            Employee::create(['employee_code' => '91003', 'name' => 'Sneak', 'joining_date' => '2025-01-01', 'employee_category_id' => $this->office->id]);
            $this->fail('A Field Staff user cannot add an Office Staff employee');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $fieldEmployee = Employee::findOrFail($this->fieldEmployee->id);
        $fieldEmployee->employee_category_id = $this->office->id;
        $this->expectException(HttpException::class);
        $fieldEmployee->save();
    }

    public function test_reports_and_internal_only_sections(): void
    {
        $this->fieldUser(['dashboard.view', 'payroll_reports.view', 'payroll_reports.sql', 'activity_log.view', 'imports.manage']);
        $engine = app(\App\Reports\ReportEngine::class);
        $result = $engine->run($engine->normalize(['dataset' => 'salary_register', 'month_from' => '2025-07', 'month_to' => '2025-07', 'search' => '9100']), false);
        $lines = json_encode($result['lines']);
        $this->assertStringContainsString('Field Ramesh', $lines);
        $this->assertStringNotContainsString('Office Suresh', $lines);

        // Raw SQL and import reach past any category: never for a category role. The activity log is
        // allowed, limited to the category (CategorySettingsAndLogTest).
        $user = auth()->user();
        $this->assertFalse($user->canAccess('payroll_reports.sql'));
        $this->assertFalse($user->canAccess('imports.manage'));
        $this->assertTrue($user->canAccess('activity_log.view'));
        $this->assertFalse($user->roles->first()->permissions->contains('code', 'payroll_reports.sql'), 'Not even saved on the role');
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_category_admin_manages_only_its_own_roles_and_users(): void
    {
        $manager = $this->fieldUser(['dashboard.view', 'rbac.view', 'rbac.manage', 'users.view', 'users.manage_roles', 'employees.view']);
        $page = $this->get(route('rbac.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Field Staff', $page);
        $this->assertStringNotContainsString('title="Payroll Officer">Payroll Officer</h4>', $page, 'Internal roles are not shown');
        $this->assertStringContainsString('title="Admin">Admin</h4>', $page);
        $this->assertStringNotContainsString('value="internal"', $page);

        // No Internal role, and only the permissions the manager has.
        $this->post(route('rbac.roles.store'), ['code' => 'boss', 'name' => 'Boss', 'status' => 1, 'group' => 'internal'])->assertSessionHasErrors('group');
        $this->post(route('rbac.roles.store'), ['code' => 'finance', 'name' => 'Finance', 'status' => 1, 'group' => (string) $this->field->id,
            'permissions' => Permission::whereIn('code', ['employees.view', 'settings.update'])->pluck('id')->all()])->assertSessionHasNoErrors();
        $finance = Role::where('code', 'fs_finance')->firstOrFail();
        $this->assertSame(['employees.view'], $finance->permissions->pluck('code')->all());

        // Internal roles and users of other groups are out of reach.
        $internal = Role::where('code', 'payroll_officer')->firstOrFail();
        $this->put(route('rbac.roles.update', $internal), ['name' => 'X', 'status' => 1])->assertForbidden();
        $other = User::create(['name' => 'Other', 'email' => 'other.user@payroll.local', 'password' => bcrypt('secret-pass')]);
        $other->roles()->sync([$internal->id]);
        $this->put(route('users.roles.update', $other), ['role_id' => $finance->id])->assertForbidden();
        $this->put(route('users.roles.update', $manager), ['role_id' => $finance->id])->assertForbidden();

        // A user with no role yet: only a role of their own category can be given.
        $new = User::create(['name' => 'New', 'email' => 'new.user@payroll.local', 'password' => bcrypt('secret-pass')]);
        $this->put(route('users.roles.update', $new), ['role_id' => $internal->id])->assertSessionHasErrors('role_id');
        $this->put(route('users.roles.update', $new), ['role_id' => $finance->id])->assertSessionHasNoErrors();
        $this->assertSame($this->field->id, $new->fresh()->categoryLimit());
        $rows = $this->getJson(route('tables.rows', 'users'))->assertOk()->json('html');
        $this->assertStringContainsString('new.user@payroll.local', $rows);
        $this->assertStringNotContainsString('other.user@payroll.local', $rows);
    }

    public function test_super_admin_can_move_a_role_between_groups(): void
    {
        $role = Role::create(['code' => 'temp_group', 'name' => 'Temp Group', 'status' => 1]);
        $this->assertTrue($role->isInternal());
        $this->put(route('rbac.roles.update', $role), ['name' => 'Temp Group', 'status' => 1, 'group' => (string) $this->office->id])->assertSessionHasNoErrors();
        $this->assertSame($this->office->id, $role->fresh()->employee_category_id);
        $page = $this->get(route('rbac.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Internal', $page);
        $this->assertStringContainsString('Sees only Office Staff employees.', $page);
    }

    public function test_roles_can_be_removed_but_not_default_or_in_use_ones(): void
    {
        $default = Role::where('code', 'payroll_officer')->firstOrFail();
        $this->delete(route('rbac.roles.destroy', $default))->assertForbidden();
        $this->assertStringContainsString('ti-lock', $this->get(route('rbac.index'))->getContent());

        $role = Role::create(['code' => 'fs_temp', 'name' => 'Temp', 'status' => 1, 'employee_category_id' => $this->field->id]);
        $user = User::create(['name' => 'Temp User', 'email' => 'temp.role@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->delete(route('rbac.roles.destroy', $role))->assertSessionHasErrors('role');
        $user->roles()->sync([]);
        $this->delete(route('rbac.roles.destroy', $role))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($role);
        // The same name can be made again.
        $this->post(route('rbac.roles.store'), ['code' => 'temp', 'name' => 'Temp', 'status' => 1, 'group' => (string) $this->field->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Role::where('code', 'fs_temp')->count());
    }

    public function test_category_user_pages_are_locked_on_their_category(): void
    {
        $page = $this->get(route('employees.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-category-lock=', $page, 'Internal users choose freely');
        $this->assertMatchesRegularExpression('/data-category-source="#[A-Za-z]+ \[name=&quot;employee_category_id&quot;\]"/', $page, 'Reports To follows the Category');

        $this->fieldUser(['dashboard.view', 'employees.view', 'employees.create']);
        $page = $this->get(route('employees.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-category-lock="' . $this->field->id . '"', $page);
        // A new employee with no category given is of the user's category.
        $employee = Employee::create(['company_id' => $this->fieldEmployee->company_id, 'employee_code' => '91004', 'name' => 'New Field', 'joining_date' => '2025-01-01']);
        $this->assertSame($this->field->id, (int) $employee->employee_category_id);
    }

    public function test_company_wide_upkeep_covers_every_category_whoever_triggers_it(): void
    {
        $officeRow = PayrollEmployee::where('employee_id', $this->officeEmployee->id)->firstOrFail();
        $run = $officeRow->run;
        $net = (float) $officeRow->net_pay;
        $this->fieldUser(['dashboard.view', 'payroll.view', 'payroll.calculate', 'employees.view']);
        $service = app(\App\Services\PayrollRunService::class);

        // Calculate Payroll by a Field Staff user: only Field Staff, so the month is not marked up to date.
        \Illuminate\Support\Facades\DB::table('payroll_runs')->where('id', $run->id)->update(['inputs_fingerprint' => 'old']);
        \Illuminate\Support\Facades\DB::table('payroll_employees')->where('id', $officeRow->id)->update(['net_pay' => 1]);
        $service->calculateDraft('2025-07', true);
        $this->assertSame('old', \Illuminate\Support\Facades\DB::table('payroll_runs')->where('id', $run->id)->value('inputs_fingerprint'));
        $this->assertSame(1.0, (float) \Illuminate\Support\Facades\DB::table('payroll_employees')->where('id', $officeRow->id)->value('net_pay'));

        // Opening the outdated month: every category is brought up to date.
        $this->assertTrue($service->refreshIfOutdated($run->fresh()));
        $this->assertSame($net, (float) \Illuminate\Support\Facades\DB::table('payroll_employees')->where('id', $officeRow->id)->value('net_pay'));
        $this->assertNotSame('old', \Illuminate\Support\Facades\DB::table('payroll_runs')->where('id', $run->id)->value('inputs_fingerprint'));

        // The day's first page, opened by a Field Staff user, still confirms Office Staff probations.
        \Illuminate\Support\Facades\DB::table('employees')->where('id', $this->officeEmployee->id)
            ->update(['status' => PayrollConstants::EMPLOYEE_PROBATION, 'probation_end_date' => '2025-09-01']);
        \Illuminate\Support\Facades\Cache::forget('probation-confirmed:' . now()->toDateString());
        $this->get(route('dashboard'))->assertOk();
        $this->assertSame(PayrollConstants::EMPLOYEE_ACTIVE, (int) \Illuminate\Support\Facades\DB::table('employees')->where('id', $this->officeEmployee->id)->value('status'));
    }

    public function test_an_employees_login_gets_a_role_of_their_own_category(): void
    {
        $fieldRole = Role::create(['code' => 'fs_staff', 'name' => 'Staff', 'status' => 1, 'employee_category_id' => $this->field->id]);
        $officeRole = Role::create(['code' => 'op_staff', 'name' => 'Staff', 'status' => 1, 'employee_category_id' => $this->office->id]);
        $internal = Role::where('code', 'employee')->firstOrFail();
        $this->fieldEmployee->update(['email' => 'field.ramesh@payroll.local']);
        $form = ['password' => 'secret-pass', 'password_confirmation' => 'secret-pass'];

        // The popup offers the roles of every group; the button tells which group this employee is in.
        $page = $this->get(route('employees.index'))->assertOk()->getContent();
        $this->assertStringContainsString('id="employeeLoginRole"', $page);
        $this->assertMatchesRegularExpression('/value="' . $fieldRole->id . '" data-parent="' . $this->field->id . '"/', $page);

        // Field Staff employee: not an Internal role, not Office Staff's; Field Staff's is fine.
        $this->post(route('employees.login', $this->fieldEmployee), $form + ['role_id' => $internal->id])->assertSessionHasErrors('role_id');
        $this->post(route('employees.login', $this->fieldEmployee), $form + ['role_id' => $officeRole->id])->assertSessionHasErrors('role_id');
        $this->post(route('employees.login', $this->fieldEmployee), $form)->assertSessionHasErrors('role_id');
        $this->post(route('employees.login', $this->fieldEmployee), $form + ['role_id' => $fieldRole->id])->assertSessionHasNoErrors();
        $user = $this->fieldEmployee->fresh()->user;
        $this->assertSame($fieldRole->id, $user->roles()->value('roles.id'));
        $this->assertSame($this->field->id, $user->fresh()->categoryLimit());

        // Later, on Users: never another category's role; Internal stays possible (an HR person who is an employee).
        $this->put(route('users.roles.update', $user), ['role_id' => $officeRole->id])->assertSessionHasErrors('role_id');
        $this->assertSame($fieldRole->id, $user->roles()->value('roles.id'));
        $this->put(route('users.roles.update', $user), ['role_id' => $internal->id])->assertSessionHasNoErrors();

        // No category: Internal roles only.
        $loose = Employee::create(['company_id' => $this->fieldEmployee->company_id, 'employee_code' => '91005', 'name' => 'No Category',
            'email' => 'no.category@payroll.local', 'joining_date' => '2025-01-01']);
        $this->post(route('employees.login', $loose), $form + ['role_id' => $fieldRole->id])->assertSessionHasErrors('role_id');
        $this->post(route('employees.login', $loose), $form + ['role_id' => $internal->id])->assertSessionHasNoErrors();
    }

    public function test_add_user_picks_a_group_then_its_roles(): void
    {
        $role = Role::create(['code' => 'op_clerk', 'name' => 'Clerk', 'status' => 1, 'employee_category_id' => $this->office->id]);
        $page = $this->get(route('users.index'))->assertOk()->getContent();
        $this->assertStringContainsString('name="role_group"', $page);
        $this->assertStringContainsString('data-depends-on="role_group"', $page);
        $this->assertMatchesRegularExpression('/value="' . $role->id . '"\s+data-parent="' . $this->office->id . '"/', $page);
        $this->assertMatchesRegularExpression('/value="' . Role::where('code', 'payroll_officer')->value('id') . '"\s+data-parent="internal"/', $page);

        $this->post(route('users.store'), ['name' => 'Office Clerk', 'email' => 'office.clerk@payroll.local', 'role_group' => (string) $this->office->id,
            'role_id' => $role->id, 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])->assertSessionHasNoErrors();
        $this->assertSame($this->office->id, User::where('email', 'office.clerk@payroll.local')->firstOrFail()->categoryLimit());

        // A category user: their one group is picked already, with only its roles.
        $loose = User::create(['name' => 'Loose', 'email' => 'loose.user@payroll.local', 'password' => bcrypt('secret-pass')]);
        $this->fieldUser(['dashboard.view', 'users.view', 'users.manage', 'users.manage_roles']);
        // A user with no role yet can be given a role, not edited or removed; one of another group is out of reach.
        $this->delete(route('users.destroy', $loose))->assertForbidden();
        $this->put(route('users.update', $loose), ['name' => 'X', 'email' => 'loose.user@payroll.local'])->assertForbidden();
        $this->delete(route('users.destroy', User::where('email', 'office.clerk@payroll.local')->firstOrFail()))->assertForbidden();
        $page = $this->get(route('users.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="' . $this->field->id . '"\s+selected/', $page);
        $this->assertStringNotContainsString('value="internal"', $page);
        $this->assertStringNotContainsString('>Clerk<', $page);
    }
}
