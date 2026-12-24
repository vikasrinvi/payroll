<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Employees → Quick Employee: change many employees and add new ones in one sheet, checked like the Employees form. */
class QuickEmployeeTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    private function employee(string $code): Employee
    {
        return Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => 'Quick ' . ['97001' => 'One', '97003' => 'Three', '97004' => 'Four'][$code],
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'esic_applicable' => true, 'pan_number' => 'ABCDE' . substr($code, -4) . 'F']);
    }

    public function test_sheet_lists_employees_and_saves_changes_and_new_rows(): void
    {
        $this->actingAs($this->admin());
        $one = $this->employee('97001');
        $category = EmployeeCategory::first() ?: EmployeeCategory::create(['name' => 'Staff', 'status' => PayrollConstants::STATUS_ACTIVE]);

        $page = $this->get(route('employees.quick'), self::AJAX)->assertOk()->getContent();
        $this->assertStringContainsString('data-qe-row="' . $one->id . '" data-code="97001"', $page);
        // Emp. Code From / To filter (in the page, as the paysheet's).
        $this->assertStringContainsString('data-qe-code-from', $page);
        $this->assertStringContainsString('data-qe-code-to', $page);
        // Every column can be picked in Columns; Code / Name / Joining Date always stay.
        $this->assertStringContainsString('value="uan_number" data-qe-column-toggle data-group="statutory" checked >', $page);
        $this->assertMatchesRegularExpression('/value="employee_code" data-qe-column-toggle data-group="basic" checked\s+disabled/', $page);
        // No empty new rows until Add row: the row waits in a template.
        $this->assertStringContainsString('data-qe-template', $page);
        $this->assertStringNotContainsString('data-qe-row="new-1"', $page);
        $this->assertStringContainsString('data-qe-category', $page);

        // One changed box on an existing employee; the rest of the employee stays as it was.
        $rows = [
            $one->id => ['bank_account_number' => '123456789012', 'bank_ifsc' => 'sbin0001234', 'employee_category_id' => (string) $category->id],
            'new-1' => ['employee_code' => '97002', 'name' => 'Quick New', 'joining_date' => '2026-10-01', 'esic_applicable' => '0', 'payment_mode' => (string) PayrollConstants::PAYMENT_BANK, 'employee_category_id' => (string) $this->defaultCategoryId()],
            'new-2' => [], // empty row: skipped
        ];
        // Employee Category is required for a new employee.
        $noCategory = $rows;
        unset($noCategory['new-1']['employee_category_id']);
        $this->postJson(route('employees.quick.save'), ['rows_json' => json_encode($noCategory)], self::AJAX)->assertStatus(422);
        $this->postJson(route('employees.quick.save'), ['rows_json' => json_encode($rows)], self::AJAX)->assertOk()
            ->assertJsonFragment(['message' => __('messages.employee.quick_saved', ['added' => 1, 'changed' => 1])]);
        $one->refresh();
        $this->assertSame('123456789012', $one->bank_account_number);
        $this->assertSame('SBIN0001234', $one->bank_ifsc, 'Cleaned like the Employees form');
        $this->assertSame($category->id, (int) $one->employee_category_id);
        $this->assertSame('ABCDE7001F', $one->pan_number, 'Untouched fields are kept');
        $new = Employee::where('employee_code', '97002')->firstOrFail();
        $this->assertSame(PayrollConstants::EMPLOYEE_ACTIVE, (int) $new->status);
        $this->assertFalse((bool) $new->esic_applicable);

        // PF = No PF: UAN / Member ID are not kept; ESIC = No: no IP number (same rule as the Employees form).
        $rows = [$new->id => ['pf_rule_id' => '', 'uan_number' => '100200300400', 'esic_applicable' => '0', 'esic_ip_number' => '1234567890']];
        $this->postJson(route('employees.quick.save'), ['rows_json' => json_encode($rows)], self::AJAX)->assertOk();
        $new->refresh();
        $this->assertNull($new->uan_number);
        $this->assertNull($new->pf_member_id);
        $this->assertNull($new->esic_ip_number);

        // A wrong row is named and not saved; the right rows are, and it can be fixed and saved again.
        $rows = [
            $one->id => ['name' => 'Quick Renamed'],
            'new-1' => ['employee_code' => '97002', 'name' => 'Same Code', 'joining_date' => '2026-10-01'],
        ];
        $response = $this->postJson(route('employees.quick.save'), ['rows_json' => json_encode($rows)], self::AJAX)->assertStatus(422);
        $this->assertStringContainsString('Same Code', json_encode($response->json('errors')));
        $this->assertSame('Quick Renamed', $one->fresh()->name);
        $this->assertSame(1, Employee::where('employee_code', '97002')->count());

        $rows['new-1'] = ['employee_code' => '97009', 'name' => 'Same Code', 'joining_date' => '2026-10-01', 'esic_applicable' => '0', 'payment_mode' => (string) PayrollConstants::PAYMENT_BANK, 'employee_category_id' => (string) $category->id];
        $this->postJson(route('employees.quick.save'), ['rows_json' => json_encode($rows)], self::AJAX)->assertOk();
        $this->assertSame(1, Employee::where('employee_code', '97009')->count());
    }

    public function test_only_the_changed_boxes_are_checked_and_old_values_stay(): void
    {
        $this->actingAs($this->admin());
        $one = $this->employee('97001');
        // Old data that the form would not take now: a name with brackets, a short UAN.
        \Illuminate\Support\Facades\DB::table('employees')->where('id', $one->id)->update(['name' => 'Amit Sharma (meerut)', 'uan_number' => '12345',
            'pf_rule_id' => app(\App\Repositories\EmployeeRepository::class)->defaultPfRuleId(), 'pf_applicable' => true]);

        // Only the joining date changed: saved, the old name and UAN stay as they were.
        $this->postJson(route('employees.quick.save'), ['rows_json' => json_encode([$one->id => ['joining_date' => '2024-05-01']])], self::AJAX)
            ->assertOk()->assertJsonPath('message', __('messages.employee.quick_saved', ['added' => 0, 'changed' => 1]));
        $one->refresh();
        $this->assertSame('2024-05-01', $one->joining_date->toDateString());
        $this->assertSame(['Amit Sharma (meerut)', '12345'], [$one->name, $one->uan_number]);

        // The name itself changed to a wrong one: refused, as on the Employees form.
        $response = $this->postJson(route('employees.quick.save'), ['rows_json' => json_encode([$one->id => ['name' => 'Amit 2']])], self::AJAX)->assertStatus(422);
        $this->assertStringContainsString('Amit Sharma (meerut) (97001)', json_encode($response->json('errors')));
        $this->assertSame('Amit Sharma (meerut)', $one->fresh()->name);

        // PF changed: its UAN is checked with it (a PF Yes with a wrong UAN is refused).
        $pfRule = $one->pf_rule_id;
        \Illuminate\Support\Facades\DB::table('employees')->where('id', $one->id)->update(['pf_rule_id' => null]);
        $response = $this->postJson(route('employees.quick.save'), ['rows_json' => json_encode([$one->id => ['pf_rule_id' => $pfRule, 'uan_number' => '12345']])], self::AJAX)->assertStatus(422);
        $this->assertStringContainsString('UAN', json_encode($response->json('errors')));
    }

    public function test_quick_employee_has_its_own_permissions(): void
    {
        $role = \App\Models\Role::create(['code' => 'qe_view_only', 'name' => 'QE view only']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('code', ['dashboard.view', 'quick_employee.view'])->pluck('id'));
        $user = User::create(['name' => 'QE Viewer', 'email' => 'qe.viewer@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->actingAs($user);

        $page = $this->get(route('employees.quick'), self::AJAX)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-qe-save', $page, 'No Save without manage');
        $this->postJson(route('employees.quick.save'), ['rows_json' => '{}'], self::AJAX)->assertForbidden();

        // Opened from a button on Employees (not the menu), shown only with its own permission.
        $role->permissions()->sync(\App\Models\Permission::whereIn('code', ['dashboard.view', 'employees.view'])->pluck('id'));
        $this->get(route('employees.quick'), self::AJAX)->assertForbidden();
        $this->assertStringNotContainsString(route('employees.quick'), $this->get(route('employees.index'))->assertOk()->getContent());
        $this->actingAs($this->admin());
        $page = $this->get(route('employees.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($page, 'href="' . route('employees.quick') . '"'), 'The button on Employees, not a menu item');
    }

    public function test_quick_salary_filters_by_employee_category(): void
    {
        $this->actingAs($this->admin());
        $category = EmployeeCategory::first() ?: EmployeeCategory::create(['name' => 'Staff', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $one = $this->employee('97003');
        $one->update(['employee_category_id' => $category->id]);

        $page = $this->get(route('salary-master.quick'), self::AJAX)->assertOk()->getContent();
        $this->assertStringContainsString('data-qs-category', $page);
        $this->assertStringNotContainsString('data-qs-department', $page);
        $this->assertStringContainsString('data-category="' . $category->id . '"', $page);
        // Only the master's categories, plus one choice for no / removed category.
        $removed = EmployeeCategory::create(['name' => 'Gone Away', 'code' => 'GONE', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->employee('97004')->update(['employee_category_id' => $removed->id]);
        $removed->delete();
        $page = $this->get(route('salary-master.quick'), self::AJAX)->assertOk()->getContent();
        $this->assertStringNotContainsString('Gone Away', $page);
        $this->assertStringContainsString('No category / removed category', $page);
        $this->assertStringContainsString('data-category="none"', $page);
    }
}
