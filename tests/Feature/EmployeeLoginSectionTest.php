<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Employee Login (My Attendance) is hidden from everyone until its permission is ticked for a role. */
class EmployeeLoginSectionTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    public function test_hidden_even_for_super_admin_until_given_then_back_hidden(): void
    {
        $this->actingAs($this->admin());

        $page = $this->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('4. Employee Login', $page, 'Section heading hidden');
        $this->assertStringNotContainsString(route('self-service.index'), $page);
        $this->get(route('self-service.index'))->assertForbidden();
        $this->assertFalse($this->admin()->canAccess('self_service.view'));
        $this->assertTrue($this->admin()->canAccess('payroll.view'), 'Other permissions still come from *');

        $superAdmin = Role::where('code', 'super_admin')->firstOrFail();
        $this->putJson(route('rbac.roles.explicit', $superAdmin), ['enable' => 1], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->assertTrue($superAdmin->permissions()->where('code', '*')->exists(), 'Super Admin keeps all permissions');
        $this->get(route('self-service.index'))->assertOk();
        $this->assertStringContainsString('4. Employee Login', $this->get(route('dashboard'))->getContent());

        $this->putJson(route('rbac.roles.explicit', $superAdmin), ['enable' => 0], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->get(route('self-service.index'))->assertForbidden();
    }

    public function test_editing_a_role_with_all_permissions_keeps_them(): void
    {
        $this->actingAs($this->admin());
        $role = Role::create(['code' => 'temp_all', 'name' => 'Temp All', 'status' => 1]);
        $star = Permission::where('code', '*')->firstOrFail();
        $role->permissions()->sync([$star->id]);

        $this->put(route('rbac.roles.update', $role), ['name' => 'Temp All', 'status' => 1, 'permissions' => []])->assertSessionHasNoErrors();

        $this->assertTrue($role->permissions()->whereKey($star->id)->exists());
    }
}
