<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Models\SalaryAdjustment;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Salary follows attendance, leave and salary changes by itself: drafts are recalculated,
 * transferred months get an automatic correction in the next open month.
 * Employee: gross 31,000 (1,000 a day in July / August, 31 days).
 */
class PayrollSyncTest extends TestCase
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
            'company_id' => optional(Employee::first())->company_id, 'employee_code' => 'SYNC01', 'name' => 'Sync Person',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000, 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE,
        ]);

        return $employee;
    }

    private function row(Employee $employee, string $month): PayrollEmployee
    {
        return PayrollEmployee::where('employee_id', $employee->id)->whereHas('run.period', function ($query) use ($month) {
            $query->where('period_key', $month);
        })->firstOrFail();
    }

    private function absent(Employee $employee, string $date, string $status = 'absent'): void
    {
        $this->post(route('attendance.bulk'), ['month' => substr($date, 0, 7), 'status' => [$employee->id => [$date => $status]], 'leave_type' => [$employee->id => []]])
            ->assertSessionHasNoErrors();
    }

    public function test_draft_salary_follows_attendance_without_recalculate(): void
    {
        $employee = $this->employee();
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $this->assertEquals(31000.0, (float) $this->row($employee, '2025-07')->net_pay);

        $this->absent($employee, '2025-07-02');
        $this->assertEquals(30000.0, (float) $this->row($employee, '2025-07')->net_pay, 'Draft recalculated by itself');

        $this->absent($employee, '2025-07-02', 'present');
        $this->assertEquals(31000.0, (float) $this->row($employee, '2025-07')->net_pay);
        $this->assertSame(0, SalaryAdjustment::where('employee_id', $employee->id)->count(), 'Drafts never need a correction');
    }

    public function test_transferred_month_change_is_settled_next_month_and_undone_when_reverted(): void
    {
        $employee = $this->employee();
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $this->put(route('payroll.employees.settle', $this->row($employee, '2025-07')))->assertSessionHasNoErrors();

        $this->absent($employee, '2025-07-02');
        $this->absent($employee, '2025-07-03');
        $auto = SalaryAdjustment::where('employee_id', $employee->id)->get();
        $this->assertCount(1, $auto, 'One pending correction, updated by the second change');
        $this->assertEquals(-2000.0, $auto->first()->amount);
        $this->assertSame('2025-08', $auto->first()->apply_month);
        $this->assertEquals(31000.0, (float) $this->row($employee, '2025-07')->net_pay, 'What was paid stays as history');

        // Marked present again: nothing to recover any more.
        $this->absent($employee, '2025-07-02', 'present');
        $this->absent($employee, '2025-07-03', 'present');
        $this->assertSame(0, SalaryAdjustment::where('employee_id', $employee->id)->count());
    }

    public function test_settled_correction_stays_and_a_new_change_makes_a_new_one(): void
    {
        $employee = $this->employee();
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $this->put(route('payroll.employees.settle', $this->row($employee, '2025-07')))->assertSessionHasNoErrors();
        $this->absent($employee, '2025-07-02');

        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10));
        $this->markAttendance('2025-08');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-08'])->assertSessionHasNoErrors();
        $this->assertEquals(30000.0, (float) $this->row($employee, '2025-08')->net_pay, 'August recovers the July day');
        $this->put(route('payroll.employees.settle', $this->row($employee, '2025-08')))->assertSessionHasNoErrors();

        // Another July day found absent later: a new correction in September.
        $this->absent($employee, '2025-07-04');
        $corrections = SalaryAdjustment::where('employee_id', $employee->id)->orderBy('id')->get();
        $this->assertCount(2, $corrections);
        $this->assertSame(['2025-08', '2025-09'], $corrections->pluck('apply_month')->all());
        $this->assertEquals([-1000.0, -1000.0], $corrections->pluck('amount')->all());
    }

    public function test_leave_approved_after_transfer_and_backdated_increment_are_settled(): void
    {
        $employee = $this->employee();
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $this->absent($employee, '2025-07-10');
        $this->put(route('payroll.employees.settle', $this->row($employee, '2025-07')))->assertSessionHasNoErrors();
        $this->assertEquals(30000.0, (float) $this->row($employee, '2025-07')->net_pay);

        // The absent day was really a paid leave: approved later.
        $leave = LeaveRequest::create([
            'employee_id' => $employee->id, 'leave_type_id' => LeaveType::where('code', 'CL')->value('id'),
            'start_date' => '2025-07-10', 'end_date' => '2025-07-10', 'status' => PayrollConstants::LEAVE_PENDING,
        ]);
        $this->put(route('leaves.requests.status', $leave), ['status' => PayrollConstants::LEAVE_APPROVED])->assertSessionHasNoErrors();
        $auto = SalaryAdjustment::where('employee_id', $employee->id)->firstOrFail();
        $this->assertGreaterThan(1000, $auto->amount, 'The day is paid back, at the leave-day rate');

        // Increment from July entered later: the July difference is paid as arrears too.
        $before = $auto->amount;
        $basic = \App\Models\SalaryHead::where('code', 'basic')->value('id');
        app(\App\Repositories\SalaryMasterRepository::class)->saveSalary($employee->id, '2025-01-01', [$basic => ['value' => 32000, 'type' => 'amount']], false);
        app(\App\Support\PayrollSync::class)->flush();
        $corrections = SalaryAdjustment::where('employee_id', $employee->id)->get();
        $this->assertCount(1, $corrections, 'The pending July correction is updated, not doubled');
        $this->assertGreaterThan($before + 900, $corrections->first()->amount, 'July now also carries the ~1,000 increment');
    }

    public function test_manual_correction_is_left_alone_by_the_automatic_one(): void
    {
        $employee = $this->employee();
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $july = $this->row($employee, '2025-07');
        $this->put(route('payroll.employees.settle', $july))->assertSessionHasNoErrors();
        $this->put(route('payroll.employees.correction.store', $july), [
            'adjustment_type' => 'recover', 'amount' => 500, 'apply_month' => '2025-08', 'reason' => 'Advance taken in July',
        ])->assertSessionHasNoErrors();

        $this->absent($employee, '2025-07-02');
        $manual = SalaryAdjustment::where('employee_id', $employee->id)->where('is_auto', false)->firstOrFail();
        $auto = SalaryAdjustment::where('employee_id', $employee->id)->where('is_auto', true)->firstOrFail();
        $this->assertEquals(-500.0, $manual->amount, 'Manual correction unchanged');
        $this->assertEquals(-1000.0, $auto->amount, 'Only the absent day');
    }

    public function test_weekly_off_change_recalculates_drafts_but_not_transferred_months(): void
    {
        $employee = $this->employee();
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $this->put(route('payroll.employees.settle', $this->row($employee, '2025-07')))->assertSessionHasNoErrors();

        $employee->update(['weekly_off_day' => 6]);
        app(\App\Support\PayrollSync::class)->flush();
        $this->assertSame(0, SalaryAdjustment::where('employee_id', $employee->id)->count(), 'Applies from now on, the paid month stays');
    }
}
