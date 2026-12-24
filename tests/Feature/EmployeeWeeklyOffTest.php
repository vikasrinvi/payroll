<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Services\PayrollPolicyService;
use App\Support\PayrollConstants;
use App\Support\WeeklyOff;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Sunday is everyone's weekly off, unless an employee has an own weekly off day (e.g. Monday). */
class EmployeeWeeklyOffTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 12, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(?int $weeklyOff): Employee
    {
        return Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => 'WO' . ($weeklyOff ?? 'D'),
            'name' => 'Weekly Off ' . ($weeklyOff ?? 'Default'),
            'joining_date' => '2026-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
            'weekly_off_day' => $weeklyOff,
        ]);
    }

    public function test_own_weekly_off_replaces_sunday(): void
    {
        $monday = $this->employee(1);
        $normal = $this->employee(null);
        $sunday = Carbon::parse('2026-09-06');
        $mondayDate = Carbon::parse('2026-09-07');

        $this->assertTrue(WeeklyOff::isOff($normal, $sunday));
        $this->assertFalse(WeeklyOff::isOff($normal, $mondayDate));
        $this->assertFalse(WeeklyOff::isOff($monday, $sunday), 'Sunday is a working day for a Monday-off employee');
        $this->assertTrue(WeeklyOff::isOff($monday, $mondayDate));

        // September 2026 has 4 Sundays and 4 Mondays: same number of offs, on other days.
        $policy = app(PayrollPolicyService::class);
        $start = Carbon::parse('2026-09-01');
        $end = Carbon::parse('2026-09-30');
        $this->assertSame(4, (int) $policy->monthSummary($monday, $start, $end)['weekly_off_days']);
        $days = collect($policy->dailyAttendance($monday, $start, $end))->keyBy('date');
        $this->assertSame('weekly_off', $days['2026-09-07']['status']);
        $this->assertNotSame('weekly_off', $days['2026-09-06']['status']);
    }

    public function test_leave_days_skip_the_employees_own_off_day(): void
    {
        $monday = $this->employee(1);
        $attendance = app(AttendanceRepository::class);

        // Sun 6 Sep to Tue 8 Sep: a Monday-off employee takes 2 leave days (Sun + Tue), others 2 (Mon + Tue).
        $this->assertSame(2.0, $attendance->countLeaveDays('2026-09-06', '2026-09-08', $monday->id));
        $this->assertSame(0.0, $attendance->countLeaveDays('2026-09-07', '2026-09-07', $monday->id), 'Only the off day: nothing to take');
        $this->assertSame(1.0, $attendance->countLeaveDays('2026-09-07', '2026-09-07'), 'Monday is a working day for others');
    }

    public function test_form_saves_weekly_off_and_sheet_shows_it(): void
    {
        $this->post(route('employees.store'), [
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'WOF1', 'name' => 'Form Monday', 'joining_date' => '2026-01-05',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'weekly_off_day' => 1,
        ])->assertSessionHasNoErrors();
        $employee = Employee::where('employee_code', 'WOF1')->firstOrFail();
        $this->assertSame(1, $employee->weekly_off_day);

        $this->post(route('employees.store'), [
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'WOF2', 'name' => 'Bad Day', 'joining_date' => '2026-01-05',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'weekly_off_day' => 9,
        ])->assertSessionHasErrors('weekly_off_day');

        $this->get(route('attendance.index', ['month' => '2026-09']))->assertOk()->assertSee('Weekly off (Monday)');
        $this->get(route('employees.history', $employee))->assertOk()->assertSee('Monday');
    }
}
