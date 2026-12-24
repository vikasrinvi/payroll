<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use App\Support\PayrollConstants;
use App\Support\WeeklyOff;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The Holiday Calendar decides the weekly off: company rule (any weekday) and employees' own day. */
class WeeklyOffCalendarTest extends TestCase
{
    use DatabaseTransactions;

    private $rule;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 12, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        Holiday::where('type', 'weekly_off')->get()->each->forceDelete();
        $this->rule = Holiday::create([
            'company_id' => optional(Employee::first())->company_id ?: \App\Models\Company::value('id'),
            'holiday_date' => '1970-01-04', 'name' => 'Every Sunday', 'type' => 'weekly_off', 'status' => PayrollConstants::STATUS_ACTIVE,
        ]);
        WeeklyOff::forget();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(string $code, ?int $weeklyOff = null): Employee
    {
        return Employee::create([
            'company_id' => $this->rule->company_id, 'employee_code' => $code, 'name' => 'Calendar ' . $code,
            'joining_date' => '2026-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'weekly_off_day' => $weeklyOff,
        ]);
    }

    public function test_company_weekly_off_comes_from_the_calendar_rule(): void
    {
        $normal = $this->employee('CAL1');
        $monday = $this->employee('CAL2', 1);
        $this->assertSame([0], WeeklyOff::defaultDays());

        // Rule moved to Saturday from the calendar form.
        $this->put(route('holidays.update', $this->rule), ['type' => 'weekly_off', 'weekday' => 6, 'name' => '', 'status' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('Every Saturday', $this->rule->fresh()->name);
        $this->assertTrue(WeeklyOff::isOff($normal->fresh(), Carbon::parse('2026-09-05')), 'Saturday off now');
        $this->assertFalse(WeeklyOff::isOff($normal->fresh(), Carbon::parse('2026-09-06')), 'Sunday is a working day now');
        $this->assertTrue(WeeklyOff::isOff($monday, Carbon::parse('2026-09-07')), 'Own day is not touched');

        // A second rule for the same weekday is refused; a dated holiday on another day is still fine.
        $this->post(route('holidays.store'), ['type' => 'weekly_off', 'weekday' => 6, 'name' => '', 'status' => 1])
            ->assertSessionHasErrors('holiday_date');

        // Rule switched off: no company weekly off at all.
        $this->delete(route('holidays.destroy', $this->rule))->assertSessionHasNoErrors();
        $this->assertSame([], WeeklyOff::defaultDays());
    }

    public function test_saved_weekly_off_days_follow_a_change(): void
    {
        $employee = $this->employee('CAL3');
        AttendanceEntry::create(['employee_id' => $employee->id, 'attendance_date' => '2026-09-06', 'status' => PayrollConstants::ATTENDANCE_WEEKLY_OFF, 'remarks' => 'Sunday']);

        // From the calendar: this employee is now off on Wednesday.
        $this->post(route('holidays.employee-weekly-off'), ['employee_ids' => [$employee->id], 'weekly_off_day' => 3])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, $employee->fresh()->weekly_off_day);
        $this->assertNull(AttendanceEntry::where('employee_id', $employee->id)->whereDate('attendance_date', '2026-09-06')->first(),
            'Old Sunday "WO" removed: it is a working day now');

        $this->get(route('holidays.index'))->assertOk()->assertSee('Set employee weekly off')->assertSee('Calendar CAL3');

        // Back to the company weekly off.
        $this->post(route('holidays.employee-weekly-off'), ['employee_ids' => [$employee->id], 'weekly_off_day' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($employee->fresh()->weekly_off_day);
    }
}
