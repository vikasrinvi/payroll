<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** An employee who left is paid for their last month up to the last working day, and not after it. */
class SeparationSalaryTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 8, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function leaver(string $code, string $lastDay): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => 'Left ' . $code,
            'joining_date' => '2025-01-01', 'separation_date' => $lastDay, 'status' => PayrollConstants::EMPLOYEE_SEPARATED]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000, 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        return $employee;
    }

    public function test_last_month_is_paid_up_to_the_last_working_day(): void
    {
        $employee = $this->leaver('SEP1', '2025-07-15');
        $earlier = $this->leaver('SEP2', '2025-06-30');

        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();

        // 1-15 July paid, 16-31 July (16 days) not employed: 31,000 x 15 / 31 = 15,000.
        $this->assertSame(15.0, (float) $row->payable_days);
        $this->assertSame(15000.0, (float) $row->net_pay);
        // The days after leaving are one "not payable" line, not an absence.
        $this->assertSame(16000.0, (float) $row->load('items')->items->firstWhere('component_name', PayrollEmployee::BEFORE_JOINING)->amount);
        $this->assertNull($row->items->firstWhere('component_name', PayrollEmployee::ATTENDANCE_DEDUCTION));
        // Left before July: no July salary.
        $this->assertFalse(PayrollEmployee::where('employee_id', $earlier->id)->exists());
    }

    public function test_attendance_after_leaving_is_not_paid_or_cut(): void
    {
        $employee = $this->leaver('SEP3', '2025-07-15');
        // An absent mark after the last working day changes nothing.
        \App\Models\AttendanceEntry::create(['employee_id' => $employee->id, 'attendance_date' => '2025-07-20', 'status' => PayrollConstants::ATTENDANCE_ABSENT]);

        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();

        $this->assertSame(15.0, (float) $row->payable_days);
        $this->assertSame(0.0, (float) $row->absent_days);
    }
}
