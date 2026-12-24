<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Salary Heads, Quick Salary, Quick Attendance and Payslips each have their own permissions. */
class ScreenPermissionsTest extends TestCase
{
    use DatabaseTransactions;

    private function userWith(array $codes): User
    {
        $role = Role::create(['code' => 'test_' . uniqid(), 'name' => 'Test role ' . uniqid(), 'status' => 1]);
        $role->permissions()->sync(Permission::whereIn('code', $codes)->pluck('id'));
        $user = User::create(['name' => 'Screen Test', 'email' => uniqid() . '@example.test', 'password' => bcrypt('secret-' . uniqid())]);
        $user->roles()->sync([$role->id]);

        return $user;
    }

    public function test_each_screen_follows_its_own_permission(): void
    {
        // Salary Master and Attendance alone do not open the quick screens, the head master or Payslips.
        $this->actingAs($this->userWith(['salary_master.view', 'attendance.view', 'payroll.view']));
        $this->get(route('salary-master.quick'))->assertForbidden();
        $this->get(route('attendance.quick'))->assertForbidden();
        $this->get(route('payroll.payslips.index'))->assertForbidden();
        $page = $this->get(route('salary-master.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-server-table="salary_heads"', $page, 'No head master without its permission');

        // With them: open, but changing heads / printing still needs the write permission.
        $this->actingAs($this->userWith(['salary_master.view', 'salary_heads.view', 'quick_salary.view', 'quick_attendance.view', 'payslips.view']));
        $this->get(route('salary-master.quick'))->assertOk();
        $this->get(route('attendance.quick'))->assertOk();
        $payslips = $this->get(route('payroll.payslips.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-payslip-print', $payslips, 'No print controls without Print');
        $this->get(route('payroll.payslips.print'))->assertForbidden();
        $page = $this->get(route('salary-master.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-server-table="salary_heads"', $page);
        $this->post(route('salary-master.heads.store'), ['name' => 'Not Allowed', 'sequence' => 70, 'add_deduct' => 1])->assertForbidden();
    }

    public function test_roles_page_shows_every_module_in_a_permission_table(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $html = $this->get(route('rbac.index'))->assertOk()->getContent();

        $this->assertStringContainsString('role-permission-table', $html);
        foreach (['Salary Heads', 'Quick Salary', 'Quick Attendance', 'Payslips', 'Payroll Reports'] as $module) {
            $this->assertStringContainsString($module, $html);
        }
        $this->assertStringContainsString('value="' . Permission::where('code', 'payslips.print')->value('id') . '"', $html);
    }
}
