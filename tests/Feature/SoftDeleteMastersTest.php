<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Delete on masters is a soft delete: hidden from lists, kept in the database, employees keep showing it. */
class SoftDeleteMastersTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    public function test_deleted_department_is_kept_and_its_code_can_be_used_again(): void
    {
        $this->postJson(route('departments.store'), ['name' => 'Soft Dept', 'code' => 'SOFTD', 'status' => 1], self::AJAX)->assertOk();
        $department = Department::where('code', 'SOFTD')->firstOrFail();
        $employee = Employee::create(['company_id' => $department->company_id, 'employee_code' => 'SOFT1', 'name' => 'Soft Person',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'department_id' => $department->id]);

        $this->deleteJson(route('departments.destroy', $department), [], self::AJAX)->assertOk();
        $this->assertSoftDeleted('departments', ['id' => $department->id]);
        $this->assertSame('Soft Dept', $employee->fresh()->department->name, 'Employee keeps showing the deleted department');
        $this->get(route('tables.rows', 'departments') . '?search=SOFTD', self::AJAX)->assertOk()->assertDontSee('Soft Dept');

        $this->postJson(route('departments.store'), ['name' => 'Soft Dept New', 'code' => 'SOFTD', 'status' => 1], self::AJAX)->assertOk();
    }

    public function test_deleted_holiday_is_kept_in_the_database(): void
    {
        $this->postJson(route('holidays.store'), ['name' => 'Soft Holiday', 'holiday_date' => '2031-01-15', 'type' => 'public', 'status' => 1], self::AJAX)->assertOk();
        $holiday = Holiday::where('name', 'Soft Holiday')->firstOrFail();
        $this->deleteJson(route('holidays.destroy', $holiday), [], self::AJAX)->assertOk();
        $this->assertSoftDeleted('holidays', ['id' => $holiday->id]);
    }
}
