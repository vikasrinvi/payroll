<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Father's name, date of birth, Aadhaar, address, unique email and the date that goes with each status. */
class EmployeeDetailsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'DET01', 'name' => 'Detail Person', 'joining_date' => '2026-01-05',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'email' => 'detail.person@example.test',
        ], $overrides);
    }

    public function test_personal_details_are_saved(): void
    {
        $this->post(route('employees.store'), $this->payload([
            'father_name' => 'Ram Prasad', 'date_of_birth' => '1995-04-12', 'aadhaar_number' => '2345 6789 0123',
            'present_line1' => 'Sipri Bazar', 'present_city' => 'Jhansi', 'present_state' => 'UP', 'present_pincode' => '284003', 'permanent_same_as_present' => 1,
        ]))->assertSessionHasNoErrors();

        $employee = Employee::where('employee_code', 'DET01')->firstOrFail();
        $this->assertSame('Ram Prasad', $employee->father_name);
        $this->assertSame('1995-04-12', $employee->date_of_birth->toDateString());
        $this->assertSame('234567890123', $employee->aadhaar_number);
        $this->assertSame('Sipri Bazar, Jhansi, Uttar Pradesh - 284003', $employee->address, 'One-line text built from the parts');
        $this->assertSame($employee->address, $employee->permanent_address, 'Same as present');
        $this->assertSame('UP', $employee->permanent_state);

        $this->get(route('employees.history', $employee))->assertOk()->assertSee('Ram Prasad')->assertSee('XXXX XXXX 0123');
    }

    public function test_email_and_aadhaar_must_be_unique(): void
    {
        $this->post(route('employees.store'), $this->payload(['aadhaar_number' => '234567890123']))->assertSessionHasNoErrors();

        $this->post(route('employees.store'), $this->payload(['employee_code' => 'DET02', 'aadhaar_number' => '234567890123']))
            ->assertSessionHasErrors(['email' => __('messages.employee.email_taken'), 'aadhaar_number' => __('messages.employee.aadhaar_taken')]);
    }

    public function test_status_needs_its_date(): void
    {
        $this->post(route('employees.store'), $this->payload(['status' => PayrollConstants::EMPLOYEE_PROBATION]))->assertSessionHasErrors('probation_end_date');
        $this->post(route('employees.store'), $this->payload(['status' => PayrollConstants::EMPLOYEE_ON_NOTICE]))->assertSessionHasErrors('notice_date');
        $this->post(route('employees.store'), $this->payload(['status' => PayrollConstants::EMPLOYEE_SEPARATED]))->assertSessionHasErrors('separation_date');
        $this->post(route('employees.store'), $this->payload(['status' => PayrollConstants::EMPLOYEE_SEPARATED, 'separation_date' => '2025-12-01']))
            ->assertSessionHasErrors('separation_date'); // before joining

        $this->post(route('employees.store'), $this->payload(['status' => PayrollConstants::EMPLOYEE_SEPARATED, 'separation_date' => '2026-09-30']))->assertSessionHasNoErrors();
        $employee = Employee::where('employee_code', 'DET01')->firstOrFail();
        $this->assertSame('2026-09-30', $employee->separation_date->toDateString());

        // Back to active: the separation date is cleared.
        $this->put(route('employees.update', $employee), $this->payload(['status' => PayrollConstants::EMPLOYEE_ACTIVE, 'separation_date' => '2026-09-30']))->assertSessionHasNoErrors();
        $this->assertNull($employee->fresh()->separation_date);
    }

    public function test_employee_list_has_login_inside_menu_and_mark_separated_opens_the_form(): void
    {
        $this->post(route('employees.store'), $this->payload())->assertSessionHasNoErrors();
        $html = $this->get(route('employees.index', ['employees' => 'search=DET01']))->assertOk()->getContent();

        $this->assertStringContainsString('data-focus="separation_date"', $html);
        $this->assertStringNotContainsString('ti-user-plus', $html, 'Create login is only in the ⋮ menu');
        $this->assertStringContainsString('data-show-if="employment_status"', $html);
        $this->assertStringContainsString('{"employment_status":"inactive"}', $html, 'Mark Separated opens the form as Inactive');
    }

    public function test_probation_over_makes_employee_active_by_itself(): void
    {
        $this->post(route('employees.store'), $this->payload([
            'status' => PayrollConstants::EMPLOYEE_PROBATION, 'probation_end_date' => now()->addDays(10)->toDateString(),
        ]))->assertSessionHasNoErrors();
        $employee = Employee::where('employee_code', 'DET01')->firstOrFail();
        $this->assertSame(PayrollConstants::EMPLOYEE_PROBATION, $employee->status, 'Still on probation before the end date');

        // The end date passes: the daily check makes them Active and keeps the date.
        \Carbon\Carbon::setTestNow(now()->addDays(11));
        $this->assertSame(1, app(\App\Repositories\EmployeeRepository::class)->confirmFinishedProbations());
        $employee->refresh();
        $this->assertSame(PayrollConstants::EMPLOYEE_ACTIVE, $employee->status);
        $this->assertNotNull($employee->probation_end_date);
        $this->assertDatabaseHas('activity_logs', ['action' => 'probation_confirmed', 'subject_id' => $employee->id, 'user_id' => null]);
        $this->get(route('employees.history', $employee))->assertOk()->assertSee('Confirmed on');
        \Carbon\Carbon::setTestNow();

        // Saved with an end date already over: Active at once.
        $this->post(route('employees.store'), $this->payload([
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'DET03', 'email' => 'det3@example.test',
            'status' => PayrollConstants::EMPLOYEE_PROBATION, 'probation_end_date' => '2026-02-01',
        ]))->assertSessionHasNoErrors();
        $this->assertSame(PayrollConstants::EMPLOYEE_ACTIVE, Employee::where('employee_code', 'DET03')->value('status'));
    }
    public function test_separate_permanent_address_and_checks(): void
    {
        $this->post(route('employees.store'), $this->payload([
            'present_line1' => 'Sipri Bazar', 'present_city' => 'Jhansi', 'present_state' => 'UP', 'present_pincode' => '284003',
            'permanent_same_as_present' => 0,
            'permanent_line1' => 'Ward 5', 'permanent_district' => 'Datia', 'permanent_state' => 'MP', 'permanent_pincode' => '475661',
        ]))->assertSessionHasNoErrors();
        $employee = Employee::where('employee_code', 'DET01')->firstOrFail();
        $this->assertFalse($employee->permanent_same_as_present);
        $this->assertSame('Ward 5, Datia, Madhya Pradesh - 475661', $employee->permanent_address);

        $this->post(route('employees.store'), $this->payload([
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'DET05', 'email' => 'det5@example.test', 'present_pincode' => '0123', 'present_state' => 'XX',
        ]))->assertSessionHasErrors(['present_pincode', 'present_state']);
    }
    public function test_status_is_active_or_inactive_with_the_stage_of_an_active_employee(): void
    {
        $base = ['employment_status' => 'active'];
        $this->post(route('employees.store'), $this->payload($base + ['employment_stage' => PayrollConstants::EMPLOYEE_PROBATION, 'probation_end_date' => now()->addMonth()->toDateString()]))
            ->assertSessionHasNoErrors();
        $this->assertSame(PayrollConstants::EMPLOYEE_PROBATION, Employee::where('employee_code', 'DET01')->value('status'));

        $this->post(route('employees.store'), $this->payload(['employee_code' => 'DET06', 'email' => 'det6@example.test', 'employment_status' => 'inactive', 'employment_stage' => 2]))
            ->assertSessionHasErrors('separation_date');
        $this->post(route('employees.store'), $this->payload(['employee_code' => 'DET06', 'email' => 'det6@example.test', 'employment_status' => 'inactive', 'employment_stage' => 2, 'separation_date' => '2026-09-30']))
            ->assertSessionHasNoErrors();
        $inactive = Employee::where('employee_code', 'DET06')->firstOrFail();
        $this->assertSame(PayrollConstants::EMPLOYEE_SEPARATED, $inactive->status, 'Inactive = separated, whatever stage was picked');
        $this->assertNull($inactive->probation_end_date);
        $this->assertSame('Inactive', PayrollConstants::employeeStatusLabel($inactive->status));
    }
    public function test_pf_and_esic_numbers_only_with_pf_and_esic(): void
    {
        $this->post(route('employees.store'), $this->payload([
            'pf_applicable' => 1, 'pf_member_id' => 'UPAGR00123450000012345', 'uan_number' => '100123456789',
            'esic_applicable' => 0, 'esic_ip_number' => '1234567890',
        ]))->assertSessionHasNoErrors();
        // (The code is taken from the PF Member ID, so find the employee by email.)
        $employee = Employee::where('email', 'detail.person@example.test')->firstOrFail();
        $this->assertTrue($employee->pf_applicable);
        $this->assertSame('UPAGR00123450000012345', $employee->pf_member_id);
        $this->assertFalse($employee->esic_applicable);
        $this->assertNull($employee->esic_ip_number, 'ESIC No: its number is not kept');

        // PF switched off: PF numbers are cleared.
        $this->put(route('employees.update', $employee), $this->payload(['employee_code' => $employee->employee_code, 'pf_applicable' => 0, 'esic_applicable' => 0]))->assertSessionHasNoErrors();
        $employee->refresh();
        $this->assertFalse($employee->pf_applicable);
        $this->assertNull($employee->pf_member_id);
        $this->assertNull($employee->uan_number);

        // A first salary in Salary Master starts with these choices.
        $this->getJson(route('salary-master.latest', $employee))->assertOk()
            ->assertJsonPath('employee.pf_applicable', 0)->assertJsonPath('employee.esic_applicable', 0);
    }
}
