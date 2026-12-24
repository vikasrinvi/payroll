<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Optional PAN / ESIC / bank details on the employee and optional monthly CTC on a salary entry. */
class EmployeeBankAndCtcTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    private function employeePayload(array $overrides = []): array
    {
        return array_merge([
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'BANK01',
            'name' => 'Bank Person',
            'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ], $overrides);
    }

    public function test_identifiers_are_cleaned_and_saved(): void
    {
        $this->post(route('employees.store'), $this->employeePayload([
            'pan_number' => 'abcde1234f',
            'esic_ip_number' => '12345 67890',
            'bank_name' => ' State Bank of India ',
            'bank_account_number' => '3012 3456 789',
            'bank_ifsc' => 'sbin0001234',
        ]))->assertSessionHasNoErrors();

        $employee = Employee::where('employee_code', 'BANK01')->firstOrFail();
        $this->assertSame('ABCDE1234F', $employee->pan_number);
        $this->assertSame('1234567890', $employee->esic_ip_number);
        $this->assertSame('State Bank of India', $employee->bank_name);
        $this->assertSame('30123456789', $employee->bank_account_number);
        $this->assertSame('SBIN0001234', $employee->bank_ifsc);
    }

    public function test_wrong_formats_are_refused_and_fields_are_optional(): void
    {
        $this->post(route('employees.store'), $this->employeePayload([
            'pan_number' => '1234ABCDE',
            'bank_ifsc' => 'SBIN1234',
            'esic_ip_number' => '123',
        ]))->assertSessionHasErrors(['pan_number', 'bank_ifsc', 'esic_ip_number']);

        $this->post(route('employees.store'), $this->employeePayload())->assertSessionHasNoErrors();
    }
}
