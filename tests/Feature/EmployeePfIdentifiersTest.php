<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EmployeePfIdentifiersTest extends TestCase
{
    use DatabaseTransactions;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => '',
            'name' => 'Pf Person',
            'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ], $overrides);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    public function test_member_id_last_four_digits_become_employee_code(): void
    {
        $this->post(route('employees.store'), $this->payload([
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'TYPED-CODE-IGNORED',
            'pf_member_id' => 'dl/cpm/0026502/000/0009876',
            'uan_number' => '1012 3456 7890',
        ]))->assertSessionHasNoErrors();

        $employee = Employee::where('name', 'Pf Person')->firstOrFail();
        $this->assertSame('9876', $employee->employee_code);
        $this->assertSame('DLCPM00265020000009876', $employee->pf_member_id);
        $this->assertSame('101234567890', $employee->uan_number);
    }

    public function test_both_fields_are_optional_and_typed_code_is_kept(): void
    {
        $this->post(route('employees.store'), $this->payload(['employee_code' => 'NOPF01']))
            ->assertSessionHasNoErrors();

        $employee = Employee::where('employee_code', 'NOPF01')->firstOrFail();
        $this->assertNull($employee->uan_number);
        $this->assertNull($employee->pf_member_id);
    }

    public function test_code_is_required_when_no_member_id(): void
    {
        $this->post(route('employees.store'), $this->payload())
            ->assertSessionHasErrors('employee_code');
    }

    public function test_invalid_and_duplicate_values_are_explained(): void
    {
        $this->post(route('employees.store'), $this->payload(['employee_code' => 'X1', 'uan_number' => '12345']))
            ->assertSessionHasErrors(['uan_number' => 'UAN must be exactly 12 digits.']);

        $this->post(route('employees.store'), $this->payload(['pf_member_id' => 'DLCPM0026502000ABCD']))
            ->assertSessionHasErrors('pf_member_id');

        $this->post(route('employees.store'), $this->payload(['pf_member_id' => 'DLCPM00265020000004321']))
            ->assertSessionHasNoErrors();

        // A different member ID ending in the same 4 digits would clash on employee code.
        $this->post(route('employees.store'), $this->payload(['name' => 'Second', 'pf_member_id' => 'MHBAN00111110000004321']))
            ->assertSessionHasErrors(['employee_code' => 'The last 4 digits of this PF Member ID (4321) are already the employee code of Pf Person. Please check the Member ID.']);
        $this->assertSame(1, Employee::where('employee_code', '4321')->count());
    }

    public function test_editing_member_id_updates_code_and_own_values_are_not_duplicates(): void
    {
        $this->post(route('employees.store'), $this->payload(['pf_member_id' => 'DLCPM00265020000005555', 'uan_number' => '100000000555']));
        $employee = Employee::where('employee_code', '5555')->firstOrFail();

        // Saving the same values again is not a "duplicate" of itself.
        $this->put(route('employees.update', $employee), $this->payload([
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => '5555', 'pf_member_id' => 'DLCPM00265020000005555', 'uan_number' => '100000000555',
        ]))->assertSessionHasNoErrors();

        $this->put(route('employees.update', $employee), $this->payload([
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => '5555', 'pf_member_id' => 'DLCPM00265020000006666', 'uan_number' => '100000000555',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('6666', $employee->fresh()->employee_code);
    }
}
