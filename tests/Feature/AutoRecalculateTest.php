<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** A draft month is calculated again by itself when the Salary Register or its run is opened after a change. */
class AutoRecalculateTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_outdated_draft_is_recalculated_on_register_and_run_view(): void
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => '90080', 'name' => 'Auto Recalc',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000]);
        $this->markAttendance('2025-07', $employee);
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->assertEqualsWithDelta(20000, $row->gross_pay, 0.01);
        $this->assertNotNull($row->run->fresh()->inputs_fingerprint);

        // Nothing changed: opening the register does not calculate again.
        $calculatedAt = $row->fresh()->updated_at;
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10, 1));
        $this->get(route('payroll.index', ['month' => '2025-07']), self::AJAX)->assertOk();
        $this->assertTrue($calculatedAt->equalTo($row->fresh()->updated_at));

        // Salary Master changed: the register shows the new salary.
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10, 2));
        EmployeeSalaryRate::where('employee_id', $employee->id)->firstOrFail()->update(['amount' => 25000]);
        $this->get(route('payroll.index', ['month' => '2025-07']), self::AJAX)->assertOk();
        $this->assertEqualsWithDelta(25000, $row->fresh()->gross_pay, 0.01);

        // Changed again: the eye button calculates first, then shows the run.
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10, 3));
        EmployeeSalaryRate::where('employee_id', $employee->id)->firstOrFail()->update(['amount' => 30000]);
        $this->get(route('payroll.runs.show', $row->run), self::AJAX)->assertOk()->assertSee('30,000.00');
        $this->assertEqualsWithDelta(30000, $row->fresh()->gross_pay, 0.01);

        // A transferred salary is never changed.
        $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();
        PayrollEmployee::where('payroll_run_id', $row->payroll_run_id)->where('status', '!=', PayrollConstants::PAYROLL_PAID)->get()
            ->each(function ($other) {
                $other->update(['status' => PayrollConstants::PAYROLL_PAID]);
            });
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10, 4));
        EmployeeSalaryRate::where('employee_id', $employee->id)->firstOrFail()->update(['amount' => 35000]);
        $this->get(route('payroll.runs.show', $row->run), self::AJAX)->assertOk();
        $this->assertEqualsWithDelta(30000, $row->fresh()->gross_pay, 0.01);
    }
}
