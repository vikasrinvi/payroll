<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** An employee's attendance starts on their joining date. */
class JoiningDateAttendanceTest extends TestCase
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

    private function employee(string $joining): Employee
    {
        return Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => 'JOIN1',
            'name' => 'Join Person',
            'joining_date' => $joining,
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
    }

    private function has(Employee $employee, string $date): bool
    {
        return AttendanceEntry::where('employee_id', $employee->id)->whereDate('attendance_date', $date)->exists();
    }

    public function test_no_attendance_or_leave_before_joining(): void
    {
        $employee = $this->employee('2025-07-15');

        $this->post(route('attendance.store'), [
            'employee_id' => $employee->id, 'attendance_date' => '2025-07-10', 'status' => PayrollConstants::ATTENDANCE_PRESENT,
        ])->assertSessionHasErrors('attendance_date');
        $this->post(route('leaves.requests.store'), [
            'employee_id' => $employee->id, 'leave_type_id' => LeaveType::where('code', 'CL')->value('id'),
            'start_date' => '2025-07-10', 'end_date' => '2025-07-16', 'status' => PayrollConstants::LEAVE_APPROVED,
        ])->assertSessionHasErrors('start_date');
        $this->assertFalse($this->has($employee, '2025-07-10'));

        $this->post(route('attendance.store'), [
            'employee_id' => $employee->id, 'attendance_date' => '2025-07-15', 'status' => PayrollConstants::ATTENDANCE_PRESENT,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->has($employee, '2025-07-15'), 'From the joining day it works');

        // Holidays only reach employees who had joined by then.
        $this->post(route('holidays.store'), ['holiday_date' => '2025-07-08', 'name' => 'Before Join', 'type' => 'company', 'status' => 1])->assertSessionHasNoErrors();
        $this->post(route('holidays.store'), ['holiday_date' => '2025-07-22', 'name' => 'After Join', 'type' => 'company', 'status' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($this->has($employee, '2025-07-08'));
        $this->assertTrue($this->has($employee, '2025-07-22'));

        $this->expectException(ValidationException::class);
        AttendanceEntry::create(['employee_id' => $employee->id, 'attendance_date' => '2025-07-01', 'status' => PayrollConstants::ATTENDANCE_PRESENT]);
    }

    public function test_moving_joining_date_later_clears_days_before_it(): void
    {
        $employee = $this->employee('2025-07-01');
        foreach (['2025-07-02', '2025-07-03', '2025-07-11'] as $date) {
            AttendanceEntry::create(['employee_id' => $employee->id, 'attendance_date' => $date, 'status' => PayrollConstants::ATTENDANCE_PRESENT]);
        }

        $this->put(route('employees.update', $employee), [
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'JOIN1', 'name' => 'Join Person', 'joining_date' => '2025-07-10', 'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($this->has($employee, '2025-07-02'));
        $this->assertFalse($this->has($employee, '2025-07-03'));
        $this->assertTrue($this->has($employee, '2025-07-11'));
    }
}
