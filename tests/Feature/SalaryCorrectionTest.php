<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\SalaryAdjustment;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * After transfer, attendance can still be corrected; the paid-too-much / too-little
 * difference is recovered or paid extra in a later month's salary, with the reason.
 */
class SalaryCorrectionTest extends TestCase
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

    private function employee(): Employee
    {
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => 'COR01',
            'name' => 'Correction Person',
            'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2025-01-01',
            'gross_monthly' => 31000, 'basic_monthly' => 15500, 'other_monthly' => 15500,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false,
            'status' => PayrollConstants::STATUS_ACTIVE,
        ]);

        return $employee;
    }

    private function row(Employee $employee, string $month): PayrollEmployee
    {
        return PayrollEmployee::with('items')->where('employee_id', $employee->id)
            ->whereHas('run.period', function ($query) use ($month) {
                $query->where('period_key', $month);
            })->firstOrFail();
    }

    private function transferredJuly(Employee $employee): PayrollEmployee
    {
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $this->put(route('payroll.employees.settle', $this->row($employee, '2025-07')))->assertSessionHasNoErrors();

        return $this->row($employee, '2025-07');
    }

    public function test_attendance_corrected_after_transfer_is_recovered_next_month_by_itself(): void
    {
        $employee = $this->employee();
        $july = $this->transferredJuly($employee);
        $paid = (float) $july->net_pay;

        $this->getJson(route('payroll.employees.correction', $july))->assertOk()->assertJsonPath('difference', 0);

        // Transfer is done, yet attendance can still be corrected (lock is off by default).
        $entry = \App\Models\AttendanceEntry::where('employee_id', $employee->id)->whereDate('attendance_date', '2025-07-02')->firstOrFail();
        $this->put(route('attendance.update', $entry), [
            'employee_id' => $employee->id, 'attendance_date' => '2025-07-02', 'status' => PayrollConstants::ATTENDANCE_ABSENT,
        ])->assertSessionHasNoErrors();
        $this->assertSame($paid, (float) $july->fresh()->net_pay, 'The transferred salary itself never changes');

        // The system worked out the difference and booked its recovery in August.
        $adjustment = SalaryAdjustment::where('employee_id', $employee->id)->firstOrFail();
        $this->assertTrue($adjustment->is_auto);
        $this->assertSame('2025-07', $adjustment->from_month);
        $this->assertSame('2025-08', $adjustment->apply_month);
        $this->assertEquals(-1000.0, $adjustment->amount, '1 day of 31,000 / 31');
        $this->getJson(route('payroll.employees.correction', $july))->assertOk()->assertJsonPath('difference', 0);

        // A manual correction may not go into the corrected month itself.
        $this->put(route('payroll.employees.correction.store', $july), [
            'adjustment_type' => 'recover', 'amount' => 1000, 'apply_month' => '2025-07', 'reason' => 'x',
        ])->assertSessionHasErrors('apply_month');

        // August salary carries the recovery line with the reason.
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10));
        $this->markAttendance('2025-08');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-08'])->assertSessionHasNoErrors();
        $august = $this->row($employee, '2025-08');
        $line = $august->items->firstWhere('component_name', 'Recovery – Jul 2025');
        $this->assertNotNull($line);
        $this->assertEquals(1000.0, (float) $line->amount);
        $this->assertSame($adjustment->reason, $line->meta['note']);
        $this->assertSame($august->id, (int) $adjustment->fresh()->payroll_employee_id);

        $this->get(route('payroll.index', ['month' => '2025-08']))->assertOk()->assertSee('Recovery – Jul 2025')->assertSee('Auto');

        // Removed before August is transferred: August is recalculated without it.
        $this->delete(route('payroll.corrections.destroy', $adjustment))->assertSessionHasNoErrors();
        $this->assertNull($this->row($employee, '2025-08')->items->firstWhere('component_name', 'Recovery – Jul 2025'));
    }

    public function test_extra_pay_is_added_to_the_draft_and_cannot_be_removed_after_its_transfer(): void
    {
        $employee = $this->employee();
        $july = $this->transferredJuly($employee);
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10));
        $this->markAttendance('2025-08');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-08'])->assertSessionHasNoErrors();
        $before = (float) $this->row($employee, '2025-08')->net_pay;

        $this->put(route('payroll.employees.correction.store', $july), [
            'adjustment_type' => 'extra', 'amount' => 1500, 'apply_month' => '2025-08', 'reason' => 'Overtime missed in July',
        ])->assertSessionHasNoErrors();

        $august = $this->row($employee, '2025-08');
        $this->assertEquals($before + 1500, (float) $august->net_pay, 'Existing draft is recalculated at once');
        $this->assertNotNull($august->items->firstWhere('component_name', 'Arrears – Jul 2025'));

        $this->put(route('payroll.employees.settle', $august))->assertSessionHasNoErrors();
        $adjustment = SalaryAdjustment::where('employee_id', $employee->id)->firstOrFail();
        $this->delete(route('payroll.corrections.destroy', $adjustment))->assertSessionHasErrors('adjustment');

        // August is transferred now: it cannot take another correction.
        $this->put(route('payroll.employees.correction.store', $july), [
            'adjustment_type' => 'extra', 'amount' => 100, 'apply_month' => '2025-08', 'reason' => 'x',
        ])->assertSessionHasErrors('apply_month');
    }

    public function test_only_transferred_salary_can_be_corrected(): void
    {
        $employee = $this->employee();
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $draft = $this->row($employee, '2025-07');

        $this->getJson(route('payroll.employees.correction', $draft))->assertStatus(422);
        $this->put(route('payroll.employees.correction.store', $draft), [
            'adjustment_type' => 'extra', 'amount' => 100, 'apply_month' => '2025-08', 'reason' => 'x',
        ])->assertSessionHasErrors('salary');
    }
}
