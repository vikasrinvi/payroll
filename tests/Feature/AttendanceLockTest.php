<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** After an employee's salary for a month is transferred, that month's attendance cannot change anywhere. */
class AttendanceLockTest extends TestCase
{
    use DatabaseTransactions;

    private const MONTH = '2025-07';

    protected function setUp(): void
    {
        parent::setUp();
        // The lock is optional (off by default); these tests cover the locked setup.
        config(['payroll.payroll_rules.lock_attendance_after_transfer' => true]);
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
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => $code,
            'name' => 'Lock ' . $code,
            'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000,
            'basic_monthly' => 15500, 'other_monthly' => 15500, 'pf_applicable' => false,
            'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE,
        ]);
        AttendanceEntry::create(['employee_id' => $employee->id, 'attendance_date' => '2025-07-08', 'status' => PayrollConstants::ATTENDANCE_ABSENT]);

        return $employee;
    }

    /** Two employees with July salary generated; only the first one transferred. */
    private function lockedAndOpen(): array
    {
        $locked = $this->employee('LCK01');
        $open = $this->employee('LCK02');
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $row = PayrollEmployee::where('employee_id', $locked->id)->firstOrFail();
        $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();
        // The days the tests write to start empty again (written directly: the lock would refuse it).
        \Illuminate\Support\Facades\DB::table('attendance_entries')->whereIn('employee_id', [$locked->id, $open->id])
            ->whereBetween('attendance_date', ['2025-07-09', '2025-07-15'])->delete();

        return [$locked, $open];
    }

    private function statusOn(Employee $employee, string $date): ?int
    {
        $status = AttendanceEntry::where('employee_id', $employee->id)->whereDate('attendance_date', $date)->value('status');

        return $status === null ? null : (int) $status;
    }

    public function test_sheet_shows_locked_row_and_save_leaves_it_unchanged(): void
    {
        [$locked, $open] = $this->lockedAndOpen();

        $this->get(route('attendance.index', ['month' => self::MONTH]))->assertOk()->assertSee(__('messages.attendance.locked_badge'));

        $this->postJson(route('attendance.bulk'), [
            'month' => self::MONTH,
            'status' => [
                $locked->id => ['2025-07-08' => 'present', '2025-07-09' => 'present'],
                $open->id => ['2025-07-08' => 'present'],
            ],
        ], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('message', __('messages.attendance.locked_rows_skipped', ['count' => 1]));

        $this->assertSame(PayrollConstants::ATTENDANCE_ABSENT, $this->statusOn($locked, '2025-07-08'), 'Transferred month stays as it was');
        $this->assertNull($this->statusOn($locked, '2025-07-09'));
        $this->assertSame(PayrollConstants::ATTENDANCE_PRESENT, $this->statusOn($open, '2025-07-08'), 'Others still save');
    }

    public function test_single_entry_leave_and_quick_attendance_are_refused(): void
    {
        [$locked] = $this->lockedAndOpen();
        $entry = AttendanceEntry::where('employee_id', $locked->id)->whereDate('attendance_date', '2025-07-08')->firstOrFail();

        $this->post(route('attendance.store'), [
            'employee_id' => $locked->id, 'attendance_date' => '2025-07-10', 'status' => PayrollConstants::ATTENDANCE_PRESENT,
        ])->assertSessionHasErrors('attendance_date');
        $this->put(route('attendance.update', $entry), [
            'employee_id' => $locked->id, 'attendance_date' => '2025-07-08', 'status' => PayrollConstants::ATTENDANCE_PRESENT,
        ])->assertSessionHasErrors('attendance_date');
        $this->delete(route('attendance.destroy', $entry))->assertSessionHasErrors('attendance_date');

        $this->post(route('leaves.requests.store'), [
            'employee_id' => $locked->id, 'leave_type_id' => LeaveType::where('code', 'CL')->value('id'),
            'start_date' => '2025-07-14', 'end_date' => '2025-07-15', 'status' => PayrollConstants::LEAVE_APPROVED,
        ])->assertSessionHasErrors('start_date');

        $this->assertSame(PayrollConstants::ATTENDANCE_ABSENT, $this->statusOn($locked, '2025-07-08'));
        $this->assertNull($this->statusOn($locked, '2025-07-10'));

        // Safety net: even code that writes directly is stopped.
        $this->expectException(ValidationException::class);
        AttendanceEntry::create(['employee_id' => $locked->id, 'attendance_date' => '2025-07-11', 'status' => PayrollConstants::ATTENDANCE_PRESENT]);
    }

    public function test_holiday_skips_locked_employee_and_lock_lifts_when_salary_is_back_to_draft(): void
    {
        [$locked, $open] = $this->lockedAndOpen();

        $this->post(route('holidays.store'), [
            'holiday_date' => '2025-07-08', 'name' => 'Lock Test Holiday', 'type' => 'company', 'status' => PayrollConstants::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors();

        $this->assertSame(PayrollConstants::ATTENDANCE_ABSENT, $this->statusOn($locked, '2025-07-08'));
        $this->assertSame(PayrollConstants::ATTENDANCE_HOLIDAY, $this->statusOn($open, '2025-07-08'));

        PayrollEmployee::where('employee_id', $locked->id)->firstOrFail()->update(['status' => PayrollConstants::PAYROLL_CALCULATED]);
        $this->post(route('attendance.store'), [
            'employee_id' => $locked->id, 'attendance_date' => '2025-07-10', 'status' => PayrollConstants::ATTENDANCE_PRESENT,
        ])->assertSessionHasNoErrors();
        $this->assertSame(PayrollConstants::ATTENDANCE_PRESENT, $this->statusOn($locked, '2025-07-10'));
    }

    public function test_by_default_transferred_month_stays_editable(): void
    {
        config(['payroll.payroll_rules.lock_attendance_after_transfer' => false]);
        [$locked] = $this->lockedAndOpen();

        $this->get(route('attendance.index', ['month' => self::MONTH]))->assertOk()
            ->assertSee(__('messages.attendance.transferred_badge'))
            ->assertDontSee(__('messages.attendance.locked_badge'));
        $this->post(route('attendance.store'), [
            'employee_id' => $locked->id, 'attendance_date' => '2025-07-10', 'status' => PayrollConstants::ATTENDANCE_PRESENT,
        ])->assertSessionHasNoErrors();
        $this->assertSame(PayrollConstants::ATTENDANCE_PRESENT, $this->statusOn($locked, '2025-07-10'));
    }
}
