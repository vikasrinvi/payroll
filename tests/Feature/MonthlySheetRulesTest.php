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
use Tests\TestCase;

/** Monthly attendance sheet: a weekly off marked absent is not paid; half-day leave counts as present; leave balance per row. */
class MonthlySheetRulesTest extends TestCase
{
    use DatabaseTransactions;

    private const MONTH = '2025-07';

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
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'MSR1', 'name' => 'Sheet Rules',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000, 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        return $employee;
    }

    public function test_weekly_off_marked_absent_is_not_paid(): void
    {
        $employee = $this->employee();
        // 6 July 2025 is a Sunday.
        $this->post(route('attendance.bulk'), ['month' => self::MONTH, 'status' => [$employee->id => ['2025-07-06' => 'absent', '2025-07-13' => 'weekly_off']]])
            ->assertSessionHasNoErrors();
        $this->assertSame(PayrollConstants::ATTENDANCE_ABSENT, (int) AttendanceEntry::where('employee_id', $employee->id)->whereDate('attendance_date', '2025-07-06')->value('status'));
        $this->assertSame(PayrollConstants::ATTENDANCE_WEEKLY_OFF, (int) AttendanceEntry::where('employee_id', $employee->id)->whereDate('attendance_date', '2025-07-13')->value('status'));

        $html = $this->get(route('attendance.index', ['month' => self::MONTH]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-field="status\[' . $employee->id . '\]\[2025-07-06\]" value="absent"/', $html);
        $this->assertStringContainsString('js-weekly-toggle', $html);

        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->assertEqualsWithDelta(1, (float) $row->lop_days, 0.001, 'One unpaid day: the Sunday');
    }

    public function test_sheet_saves_changed_rows_sent_as_json_in_the_background(): void
    {
        $employee = $this->employee();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        // More boxes than PHP's max_input_vars (1000) would allow as separate fields.
        $status = [];
        for ($i = 0; $i < 1200; $i++) {
            $status[90000000 + $i] = ['2025-07-01' => 'present'];
        }
        $status[$employee->id] = ['2025-07-01' => 'present', '2025-07-02' => 'leave', '2025-07-03' => ''];
        $json = json_encode(['status' => $status, 'leave_type' => [$employee->id => ['2025-07-02' => $cl->id]], 'leave_part' => [$employee->id => ['2025-07-02' => 'second_half']]]);

        $this->postJson(route('attendance.bulk'), ['month' => self::MONTH, 'sheet_json' => $json], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('message', __('messages.attendance.sheet_saved_month', ['month' => 'Jul 2025']));
        $entries = AttendanceEntry::where('employee_id', $employee->id)->whereBetween('attendance_date', ['2025-07-01', '2025-07-31'])->get()->keyBy(function ($entry) {
            return Carbon::parse($entry->attendance_date)->toDateString();
        });
        $this->assertSame(PayrollConstants::ATTENDANCE_PRESENT, (int) $entries['2025-07-01']->status);
        $this->assertSame([PayrollConstants::ATTENDANCE_LEAVE, $cl->id, 'second_half'], [(int) $entries['2025-07-02']->status, (int) $entries['2025-07-02']->leave_type_id, $entries['2025-07-02']->leave_day_part]);
        $this->assertArrayNotHasKey('2025-07-03', $entries->all(), 'Blank stays not marked');
        $this->assertSame(\App\Models\BackgroundTask::TYPE_ATTENDANCE_SHEET, \App\Models\BackgroundTask::latest('id')->value('type'));

        // Nothing changed: nothing to do.
        $this->postJson(route('attendance.bulk'), ['month' => self::MONTH, 'sheet_json' => json_encode(['status' => []])], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('message', __('messages.attendance.sheet_nothing'));
        $html = $this->get(route('attendance.index', ['month' => self::MONTH]))->getContent();
        $this->assertStringContainsString('data-sheet-json', $html);
        $this->assertStringNotContainsString('name="status[', $html);
    }

    public function test_half_day_leave_counts_as_present_and_balances_are_on_the_row(): void
    {
        $employee = $this->employee();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $this->post(route('attendance.bulk'), ['month' => self::MONTH,
            'status' => [$employee->id => ['2025-07-01' => 'present', '2025-07-02' => 'leave']],
            'leave_type' => [$employee->id => ['2025-07-02' => $cl->id]],
            'leave_part' => [$employee->id => ['2025-07-02' => 'first_half']]])->assertSessionHasNoErrors();

        $html = $this->get(route('attendance.index', ['month' => self::MONTH]))->assertOk()->getContent();
        preg_match('/<tr data-employee-row data-leave-balance=\'([^\']*)\'[^>]*data-search="msr1 [^"]*".*?<\/tr>/s', $html, $row);
        $this->assertNotEmpty($row, 'Row of the employee');
        $balance = json_decode(html_entity_decode($row[1]), true);
        $this->assertArrayHasKey((string) $cl->id, $balance);
        $this->assertArrayNotHasKey((string) LeaveType::where('code', LeaveType::LOSS_OF_PAY)->value('id'), $balance);
        // 1 present + the worked half of the half-day leave = 1.5 present; leave 0.5 (both halves paid).
        $this->assertMatchesRegularExpression('/data-present-count>1.5</', $row[0]);
        $this->assertMatchesRegularExpression('/data-leave-count>0.5</', $row[0]);
    }
}
