<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Users page: add, edit, remove login users; a user need not be an employee. */
class UserManagementTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_add_edit_and_remove_a_user_who_is_not_an_employee(): void
    {
        $role = Role::where('code', '!=', 'super_admin')->firstOrFail();
        $this->get(route('users.index'))->assertOk()->assertSee('Add User')->assertSee('id="userModal"', false);

        $this->postJson(route('users.store'), ['name' => 'HR Desk', 'email' => 'hrdesk@example.test', 'phone' => '9876543210', 'role_id' => $role->id,
            'password' => 'Secret@123', 'password_confirmation' => 'Secret@123'], self::AJAX)->assertOk();
        $user = User::where('email', 'hrdesk@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Secret@123', $user->password));
        $this->assertTrue($user->hasRole($role->code));
        $this->assertNull($user->employee, 'A user need not be an employee');

        $this->postJson(route('users.store'), ['name' => 'Copy', 'email' => 'hrdesk@example.test', 'password' => 'Secret@123', 'password_confirmation' => 'Secret@123'], self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson(route('users.store'), ['name' => 'No Pass', 'email' => 'nopass@example.test'], self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('password');

        // Edit without a password keeps the old one.
        $this->putJson(route('users.update', $user), ['name' => 'HR Office', 'email' => 'hroffice@example.test', 'role_id' => ''], self::AJAX)->assertOk();
        $user->refresh();
        $this->assertSame('HR Office', $user->name);
        $this->assertTrue(Hash::check('Secret@123', $user->password));
        $this->assertCount(0, $user->roles);

        $this->deleteJson(route('users.destroy', $user), [], self::AJAX)->assertOk();
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        // Its email can be used again.
        $this->postJson(route('users.store'), ['name' => 'HR Again', 'email' => 'hroffice@example.test', 'password' => 'Secret@123', 'password_confirmation' => 'Secret@123'], self::AJAX)->assertOk();
    }

    public function test_removing_an_employees_login_keeps_the_employee(): void
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'USR01', 'name' => 'Login Person',
            'email' => 'loginperson@example.test', 'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->post(route('employees.login', $employee), ['password' => 'Secret@123', 'password_confirmation' => 'Secret@123',
            'role_id' => \App\Models\Role::where('code', 'employee')->value('id')])->assertSessionHasNoErrors();
        $user = $employee->fresh()->user;
        $this->assertNotNull($user);
        $this->get(route('tables.rows', 'users') . '?search=Login+Person', self::AJAX)->assertOk()->assertSee('USR01');

        $this->deleteJson(route('users.destroy', $user), [], self::AJAX)->assertOk();
        $this->assertNull($employee->fresh()->user_id);
        $this->assertNotNull(Employee::find($employee->id), 'Employee stays');
    }

    public function test_main_admin_and_own_login_are_not_changed_here(): void
    {
        $this->deleteJson(route('users.destroy', $this->admin), [], self::AJAX)->assertStatus(422);
        $this->putJson(route('users.update', $this->admin), ['name' => 'X', 'email' => 'x@example.test'], self::AJAX)->assertStatus(422);
        $this->assertNotSoftDeleted('users', ['id' => $this->admin->id]);
    }
}
