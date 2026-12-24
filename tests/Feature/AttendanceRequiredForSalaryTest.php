<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** An unmarked working day must not be paid: salary waits until the month's attendance is marked. */
class AttendanceRequiredForSalaryTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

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

    private function employee(string $code): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => "Att $code",
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000, 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        return $employee;
    }

    /** Present on every day of July 2025 (offs too, so holidays of the test data do not matter). */
    private function markJuly(Employee $employee): void
    {
        AttendanceEntry::withoutEvents(function () use ($employee) {
            for ($date = Carbon::create(2025, 7, 1); $date->month === 7; $date->addDay()) {
                AttendanceEntry::create(['employee_id' => $employee->id, 'attendance_date' => $date->toDateString(), 'status' => PayrollConstants::ATTENDANCE_PRESENT]);
            }
        });
    }

    private function rows(Employee $employee)
    {
        return PayrollEmployee::where('employee_id', $employee->id)->whereHas('run.period', function ($query) {
            $query->where('period_key', '2025-07');
        });
    }

    public function test_no_salary_without_attendance(): void
    {
        $one = $this->employee('ATT1');

        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-07'], self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('salary');
        $this->assertSame(0, $this->rows($one)->count());

        // Recalculate / Add Missing for the whole month leaves this employee out and says so.
        $message = $this->postJson(route('payroll.calculate'), ['period_month' => '2025-07'], self::AJAX)->assertOk()->json('message');
        $this->assertStringContainsString('attendance is not fully marked', $message);
        $this->assertSame(0, $this->rows($one)->count());
    }

    public function test_salary_is_generated_once_attendance_is_marked(): void
    {
        $one = $this->employee('ATT2');
        $this->markJuly($one);

        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $row = $this->rows($one)->firstOrFail();
        $this->assertEquals(31000.0, (float) $row->net_pay);

        // A day cleared again: the Recalculate button refuses, the salary stays as it was.
        AttendanceEntry::withoutEvents(function () use ($one) {
            AttendanceEntry::where('employee_id', $one->id)->whereDate('attendance_date', '2025-07-02')->delete();
        });
        $this->putJson(route('payroll.employees.recalculate', $row), [], self::AJAX)->assertStatus(422)->assertJsonValidationErrors('salary');
        $this->assertEquals(31000.0, (float) $row->fresh()->net_pay);
    }

    /** A salary generated earlier whose attendance has a gap again is not transferred, alone or with Release All. */
    public function test_salary_with_unmarked_attendance_is_not_transferred(): void
    {
        $gap = $this->employee('ATT3');
        $full = $this->employee('ATT4');
        $this->markJuly($gap);
        $this->markJuly($full);
        foreach ([$gap, $full] as $employee) {
            $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        }
        $gapRow = $this->rows($gap)->firstOrFail();
        $fullRow = $this->rows($full)->firstOrFail();

        AttendanceEntry::withoutEvents(function () use ($gap) {
            AttendanceEntry::where('employee_id', $gap->id)->whereDate('attendance_date', '2025-07-02')->delete();
        });

        $this->putJson(route('payroll.employees.settle', $gapRow), [], self::AJAX)->assertStatus(422)->assertJsonValidationErrors('salary');
        $this->assertNotSame(PayrollConstants::PAYROLL_PAID, $gapRow->fresh()->status);

        $message = $this->putJson(route('payroll.release-all'), ['period_month' => '2025-07'], self::AJAX)->assertOk()->json('message');
        $this->assertStringContainsString('Held back', $message);
        $this->assertNotSame(PayrollConstants::PAYROLL_PAID, $gapRow->fresh()->status);
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $fullRow->fresh()->status);

        // Once the day is marked the salary can be transferred.
        AttendanceEntry::withoutEvents(function () use ($gap) {
            AttendanceEntry::create(['employee_id' => $gap->id, 'attendance_date' => '2025-07-02', 'status' => PayrollConstants::ATTENDANCE_PRESENT]);
        });
        $this->putJson(route('payroll.employees.settle', $gapRow), [], self::AJAX)->assertOk();
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $gapRow->fresh()->status);
    }
}
