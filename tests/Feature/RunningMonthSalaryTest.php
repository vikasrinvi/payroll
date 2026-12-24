<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Salary of the month still running (e.g. made on the 30th): only after the "not completed" popup. */
class RunningMonthSalaryTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2031, 3, 30, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_running_month_is_blank_with_a_message_and_generates_only_after_the_popup(): void
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'RUN1', 'name' => 'Running Month',
            'joining_date' => '2031-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $this->defaultCategoryId()]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2031-01-01', 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->markAttendance('2031-03', $employee); // up to yesterday (29 Mar); 30–31 Mar are not marked yet

        // The register: no list, the message, and Generate Salary with the "not completed" popup.
        $page = $this->get(route('payroll.index', ['month' => '2031-03', 'cat' => ['']]), self::AJAX)->assertOk()->getContent();
        $this->assertStringContainsString(e(__('messages.payroll.month_incomplete_empty', ['month' => 'March 2031'])), $page);
        $this->assertStringNotContainsString('Wait till month end', $page, 'No employee rows while nothing is made');
        $this->assertStringContainsString('name="allow_incomplete" value="1"', $page);
        $this->assertStringContainsString(e(__('messages.payroll.month_incomplete_title', ['month' => 'March 2031'])), $page);

        // Without accepting the popup: refused; after it: made (the 2 days left paid as present); a future month never.
        $this->postJson(route('payroll.calculate'), ['period_month' => '2031-03'], self::AJAX)->assertStatus(422);
        $this->postJson(route('payroll.calculate'), ['period_month' => '2031-04', 'allow_incomplete' => 1], self::AJAX)->assertStatus(422);
        $this->postJson(route('payroll.calculate'), ['period_month' => '2031-03', 'allow_incomplete' => 1], self::AJAX)->assertOk();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->assertEquals(31000.0, (float) $row->net_pay, 'Full month: the days still to come are paid as present');

        // Now the list shows the salary as usual.
        $page = $this->get(route('payroll.index', ['month' => '2031-03', 'cat' => ['']]), self::AJAX)->getContent();
        $this->assertStringNotContainsString(e(__('messages.payroll.month_incomplete_empty', ['month' => 'March 2031'])), $page);
        $this->assertStringContainsString('Running Month', $page);
    }
}
