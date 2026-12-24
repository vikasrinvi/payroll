<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Employees → tick rows → Delete ticked: only employees with no history go; the others are named. */
class EmployeeBulkDeleteTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 8, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(string $code): Employee
    {
        return Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => "Bulk $code",
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
    }

    public function test_ticked_employees_without_history_are_deleted_and_the_others_named(): void
    {
        $plain = $this->employee('BD01');
        $other = $this->employee('BD02');
        $paid = $this->employee('BD03');
        $this->addSalary(['employee_id' => $paid->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000, 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->markAttendance('2025-07', $paid);
        $this->postJson(route('payroll.employees.generate', $paid), ['period_month' => '2025-07'], self::AJAX)->assertOk();

        $page = $this->get(route('employees.index'), self::AJAX)->assertOk()->getContent();
        $this->assertStringContainsString('data-employee-bulk', $page);
        $this->assertStringContainsString('data-st-select-all', $page);

        $this->postJson(route('employees.bulk-delete'), ['ids' => [$plain->id, $other->id, $paid->id]], self::AJAX)
            ->assertOk()
            ->assertJsonPath('message', __('messages.employee.bulk_deleted', ['count' => 2]) . ' '
                . __('messages.employee.bulk_kept', ['names' => __('messages.employee.bulk_kept_salary', ['name' => 'BD03 Bulk BD03'])]));
        $this->assertSoftDeleted('employees', ['id' => $plain->id]);
        $this->assertSoftDeleted('employees', ['id' => $other->id]);
        $this->assertNotNull(Employee::find($paid->id), 'Salary made: kept');

        // The code is free again.
        $this->employee('BD01');
        $this->postJson(route('employees.bulk-delete'), ['ids' => []], self::AJAX)->assertStatus(422);
    }

    public function test_category_filter_and_tick_all_that_match(): void
    {
        $category = \App\Models\EmployeeCategory::create(['name' => 'Bulk Cat', 'code' => 'BKC', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $in = $this->employee('BD11');
        $in->update(['employee_category_id' => $category->id]);
        $alsoIn = $this->employee('BD12');
        $alsoIn->update(['employee_category_id' => $category->id]);
        $out = $this->employee('BD13');

        $table = app(\App\Tables\TableRegistry::class)->make('employees');
        $ids = $table->filteredQuery($table->state(['f_category' => [(string) $category->id]]))->pluck('employees.id')->all();
        $this->assertEqualsCanonicalizing([$in->id, $alsoIn->id], $ids);
        $this->assertContains($out->id, $table->filteredQuery($table->state(['f_category' => ['none']]))->pluck('employees.id')->all());

        // Every employee the filters find, not only the ticked page.
        $this->postJson(route('employees.bulk-delete'), ['all_matching' => '1', 'table' => http_build_query(['f_category' => [$category->id], 'page' => 3])], self::AJAX)
            ->assertOk()->assertJsonPath('message', __('messages.employee.bulk_deleted', ['count' => 2]));
        $this->assertSoftDeleted('employees', ['id' => $in->id]);
        $this->assertSoftDeleted('employees', ['id' => $alsoIn->id]);
        $this->assertNotNull(Employee::find($out->id));
    }

    public function test_without_the_delete_permission_there_is_no_bulk_delete(): void
    {
        $role = \App\Models\Role::create(['code' => 'emp_view_only', 'name' => 'Employees view only']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('code', ['dashboard.view', 'employees.view'])->pluck('id'));
        $user = User::create(['name' => 'Viewer', 'email' => 'bulk.viewer@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->actingAs($user);
        $page = $this->get(route('employees.index'), self::AJAX)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-employee-bulk', $page);
        $this->assertStringNotContainsString('data-st-row-select', $page);
        $this->postJson(route('employees.bulk-delete'), ['ids' => [1]], self::AJAX)->assertForbidden();
    }
}
