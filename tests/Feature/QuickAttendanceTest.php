<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Repositories\QuickAttendanceRepository;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Quick attendance: totals per employee become day-wise attendance. */
class QuickAttendanceTest extends TestCase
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
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => 'QA01',
            'name' => 'Quick Test',
            'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id,
            'effective_from' => '2025-01-01',
            'gross_monthly' => 31000,
            'basic_monthly' => 15500,
            'other_monthly' => 15500,
            'pf_applicable' => false,
            'esic_applicable' => false,
            'income_tax_applicable' => false,
            'status' => PayrollConstants::STATUS_ACTIVE,
        ]);

        return $employee;
    }

    private function row(Employee $employee): array
    {
        return app(QuickAttendanceRepository::class)->sheet(self::MONTH)['rows']->first(function ($row) use ($employee) {
            return $row['employee']->id === $employee->id;
        });
    }

    private function save(Employee $employee, array $values)
    {
        return $this->postJson(route('attendance.quick.save'), [
            'month' => self::MONTH,
            'rows_json' => json_encode([$employee->id => $values]),
        ], ['X-Requested-With' => 'XMLHttpRequest']);
    }

    private function entries(Employee $employee, int $status, ?int $typeId = null): int
    {
        return AttendanceEntry::where('employee_id', $employee->id)
            ->whereBetween('attendance_date', ['2025-07-01', '2025-07-31'])
            ->where('status', $status)
            ->when($typeId, function ($query) use ($typeId) {
                $query->where('leave_type_id', $typeId);
            })
            ->count();
    }

    public function test_totals_create_day_wise_attendance_used_by_payroll(): void
    {
        $employee = $this->employee();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $sl = LeaveType::where('code', 'ML')->firstOrFail();
        $days = count($this->row($employee)['days']['working_dates']);

        $this->get(route('attendance.quick', ['month' => self::MONTH]))->assertOk()->assertSee('Quick Test');

        $this->save($employee, ['present' => $days - 4, 'absent' => 1, 'leave' => [$cl->id => 2, $sl->id => 1]])
            ->assertOk()
            ->assertJsonPath('message', __('messages.attendance.quick_saved', ['count' => 1]));
        // Checked at once, saved by a background task.
        $this->assertSame(\App\Models\BackgroundTask::TYPE_QUICK_ATTENDANCE, \App\Models\BackgroundTask::latest('id')->value('type'));

        $this->assertSame($days - 4, $this->entries($employee, PayrollConstants::ATTENDANCE_PRESENT));
        $this->assertSame(1, $this->entries($employee, PayrollConstants::ATTENDANCE_ABSENT));
        $this->assertSame(2, $this->entries($employee, PayrollConstants::ATTENDANCE_LEAVE, $cl->id));
        $this->assertSame(1, $this->entries($employee, PayrollConstants::ATTENDANCE_LEAVE, $sl->id));

        $row = $this->row($employee);
        $this->assertEquals($days - 4, $row['present']);
        $this->assertEquals(2, $row['leave'][$cl->id]);

        // Payroll pays everything except the absent day.
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $payroll = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->assertEqualsWithDelta($row['days']['salary_days'] - 1, (float) $payroll->payable_days, 0.001);
    }

    public function test_unchanged_totals_keep_dates_corrected_on_the_sheet(): void
    {
        $employee = $this->employee();
        $days = count($this->row($employee)['days']['working_dates']);
        $this->save($employee, ['present' => $days - 1, 'absent' => 1, 'leave' => []])->assertOk();

        // Absent day moved to another date on the attendance sheet.
        $absent = AttendanceEntry::where('employee_id', $employee->id)->where('status', PayrollConstants::ATTENDANCE_ABSENT)->firstOrFail();
        $present = AttendanceEntry::where('employee_id', $employee->id)->where('status', PayrollConstants::ATTENDANCE_PRESENT)->orderBy('attendance_date')->firstOrFail();
        $absent->update(['status' => PayrollConstants::ATTENDANCE_PRESENT]);
        $present->update(['status' => PayrollConstants::ATTENDANCE_ABSENT]);

        $this->save($employee, ['present' => $days - 1, 'absent' => 1, 'leave' => []])
            ->assertOk()
            ->assertJsonPath('message', __('messages.attendance.quick_nothing'));
        $this->assertSame(PayrollConstants::ATTENDANCE_ABSENT, (int) $present->fresh()->status);
    }

    public function test_changing_one_total_moves_only_one_day_and_keeps_sheet_dates(): void
    {
        $employee = $this->employee();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $dates = $this->row($employee)['days']['working_dates'];

        // Exact attendance from the sheet: everything present, absent on the 2nd working day.
        foreach ($dates as $index => $date) {
            AttendanceEntry::create([
                'employee_id' => $employee->id,
                'attendance_date' => $date,
                'status' => $index === 1 ? PayrollConstants::ATTENDANCE_ABSENT : PayrollConstants::ATTENDANCE_PRESENT,
            ]);
        }
        $before = AttendanceEntry::where('employee_id', $employee->id)->pluck('status', 'attendance_date')->mapWithKeys(function ($status, $date) {
            return [substr($date, 0, 10) => (int) $status];
        });

        // On the quick page one present day becomes a CL.
        $this->save($employee, ['present' => count($dates) - 2, 'absent' => 1, 'leave' => [$cl->id => 1]])->assertOk();

        $after = AttendanceEntry::where('employee_id', $employee->id)
            ->whereIn('attendance_date', $dates)
            ->get()
            ->keyBy(function ($entry) {
                return substr($entry->attendance_date, 0, 10);
            });
        $changed = collect($dates)->filter(function ($date) use ($before, $after) {
            return $before[$date] !== (int) $after[$date]->status;
        })->values();

        $this->assertCount(1, $changed, 'Only one day may change');
        $this->assertSame(end($dates), $changed[0], 'The latest present day becomes the leave');
        $this->assertSame($cl->id, (int) $after[end($dates)]->leave_type_id);
        $this->assertSame(PayrollConstants::ATTENDANCE_ABSENT, (int) $after[$dates[1]]->status, 'Absent date from the sheet is kept');
    }

    public function test_leave_above_balance_and_too_many_days_are_refused(): void
    {
        $employee = $this->employee();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $row = $this->row($employee);

        $this->save($employee, ['present' => 0, 'absent' => 0, 'leave' => [$cl->id => (int) floor($row['balance'][$cl->id]) + 1]])
            ->assertStatus(422);
        // Absent may take Sundays / holidays too, but not more days than the month has (up to today); leave only working days.
        $this->save($employee, ['absent' => count($row['days']['working_dates']) + count($row['days']['off_dates']) + count($row['days']['future_dates']) + 1, 'leave' => []])
            ->assertStatus(422);
        $this->save($employee, ['absent' => 0, 'leave' => [$cl->id => count($row['days']['working_dates']) + 1]])
            ->assertStatus(422);

        $this->assertSame(0, $this->entries($employee, PayrollConstants::ATTENDANCE_PRESENT));
    }

    public function test_absent_above_working_days_takes_sundays_and_cuts_payable_days(): void
    {
        $employee = $this->employee();
        $row = $this->row($employee);
        $all = count($row['days']['working_dates']) + count($row['days']['off_dates']);
        $this->assertSame(31, $all, 'All of July is past');

        // Worked 3 days of 31: 28 absent, Sundays included.
        $this->save($employee, ['absent' => 28, 'leave' => []])->assertOk();
        $this->assertSame(28, $this->entries($employee, PayrollConstants::ATTENDANCE_ABSENT));
        // Every working day is absent, the rest on Sundays / holidays; the offs left stay paid.
        $working = count($row['days']['working_dates']);
        $this->assertSame(0, $this->entries($employee, PayrollConstants::ATTENDANCE_PRESENT));
        $this->assertSame($all - 28, $this->entries($employee, PayrollConstants::ATTENDANCE_WEEKLY_OFF) + $this->entries($employee, PayrollConstants::ATTENDANCE_HOLIDAY));
        $this->assertSame($working, AttendanceEntry::where('employee_id', $employee->id)->whereIn('attendance_date', $row['days']['working_dates'])
            ->where('status', PayrollConstants::ATTENDANCE_ABSENT)->count());
        $this->assertEquals(28, $this->row($employee)['absent']);

        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $payroll = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->assertEqualsWithDelta($row['days']['salary_days'] - 28, (float) $payroll->payable_days, 0.001);

        // Back to 1 absent: the Sundays are weekly off again.
        $this->save($employee, ['absent' => 1, 'leave' => []])->assertOk();
        $this->assertSame(1, $this->entries($employee, PayrollConstants::ATTENDANCE_ABSENT));
        $this->assertSame(count($row['days']['off_dates']), $this->entries($employee, PayrollConstants::ATTENDANCE_WEEKLY_OFF)
            + $this->entries($employee, PayrollConstants::ATTENDANCE_HOLIDAY));
    }

    public function test_absent_can_cover_the_whole_current_month(): void
    {
        $employee = $this->employee();
        // August 2025 on 5 August: 31 absent takes the days still to come too; no salary at all.
        $this->postJson(route('attendance.quick.save'), ['month' => '2025-08', 'rows_json' => json_encode([$employee->id => ['absent' => 31, 'leave' => []]])],
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame(31, AttendanceEntry::where('employee_id', $employee->id)->whereBetween('attendance_date', ['2025-08-01', '2025-08-31'])
            ->where('status', PayrollConstants::ATTENDANCE_ABSENT)->count());
        $this->postJson(route('attendance.quick.save'), ['month' => '2025-08', 'rows_json' => json_encode([$employee->id => ['absent' => 32, 'leave' => []]])],
            ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422);
        // Down to 2: the future days are not absent any more.
        $this->postJson(route('attendance.quick.save'), ['month' => '2025-08', 'rows_json' => json_encode([$employee->id => ['absent' => 2, 'leave' => []]])],
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame(0, AttendanceEntry::where('employee_id', $employee->id)->whereBetween('attendance_date', ['2025-08-06', '2025-08-31'])->count());
    }

    public function test_quick_attendance_filters_by_employee_category(): void
    {
        $employee = $this->employee();
        $html = $this->get(route('attendance.quick', ['month' => self::MONTH]))->assertOk()->getContent();
        $this->assertStringContainsString('data-qa-category', $html);
        $this->assertStringContainsString('No category / removed category', $html);
        $this->assertMatchesRegularExpression('/data-qa-row="' . $employee->id . '"[^>]*data-category="none"/s', $html);
    }

    public function test_transferred_salary_month_is_locked(): void
    {
        config(['payroll.payroll_rules.lock_attendance_after_transfer' => true]);
        $employee = $this->employee();
        $days = count($this->row($employee)['days']['working_dates']);
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        PayrollEmployee::where('employee_id', $employee->id)->update(['status' => PayrollConstants::PAYROLL_PAID]);

        $this->assertTrue($this->row($employee)['locked']);
        $this->save($employee, ['present' => $days - 1, 'absent' => 1, 'leave' => []])->assertStatus(422);
    }
    public function test_half_day_leave_and_half_present(): void
    {
        $employee = $this->employee();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $days = count($this->row($employee)['days']['working_dates']);

        // 1.5 CL: one full CL day + one half CL day (its other half worked) -> present ends in .5.
        $this->save($employee, ['present' => $days - 1.5, 'absent' => 0, 'leave' => [$cl->id => 1.5]])->assertOk();
        $this->assertSame(2, $this->entries($employee, PayrollConstants::ATTENDANCE_LEAVE, $cl->id));
        $this->assertSame(1, AttendanceEntry::where('employee_id', $employee->id)->where('leave_type_id', $cl->id)->where('leave_day_part', 'first_half')->count());
        $row = $this->row($employee);
        $this->assertEquals($days - 1.5, $row['present']);
        $this->assertEquals(1.5, $row['leave'][$cl->id]);

        // Payroll pays all of it (CL is paid).
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($row['days']['salary_days'], (float) PayrollEmployee::where('employee_id', $employee->id)->firstOrFail()->payable_days, 0.001);
    }

    private function setLeaveLeft(Employee $employee, LeaveType $type, float $left): void
    {
        $balance = $this->row($employee)['balance'][$type->id];
        if ($balance == $left) {
            return;
        }
        $this->post(route('leaves.extra.store'), [
            'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => 2025, 'days' => $left - $balance, 'reason' => 'Test',
        ])->assertSessionHasNoErrors();
    }

    public function test_el_above_its_balance_is_taken_from_cl_then_ml(): void
    {
        $employee = $this->employee();
        $el = LeaveType::where('code', 'EL')->firstOrFail();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $ml = LeaveType::where('code', 'ML')->firstOrFail();
        $this->setLeaveLeft($employee, $el, 1);
        $this->setLeaveLeft($employee, $cl, 1);
        $this->setLeaveLeft($employee, $ml, 2);

        $this->save($employee, ['absent' => 0, 'leave' => [$el->id => 3.5]])->assertOk();
        $row = $this->row($employee);
        $this->assertEquals(1, $row['leave'][$el->id]);
        $this->assertEquals(1, $row['leave'][$cl->id]);
        $this->assertEquals(1.5, $row['leave'][$ml->id]);

        // Saved again unchanged: nothing moves.
        $this->save($employee, ['absent' => 0, 'leave' => [$el->id => 1, $cl->id => 1, $ml->id => 1.5]])->assertOk();
        $this->assertEquals(1.5, $this->row($employee)['leave'][$ml->id]);
    }

    public function test_el_above_all_leave_left_is_refused_and_el_is_not_disabled(): void
    {
        $employee = $this->employee();
        $el = LeaveType::where('code', 'EL')->firstOrFail();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $ml = LeaveType::where('code', 'ML')->firstOrFail();
        $this->setLeaveLeft($employee, $el, 0);
        $this->setLeaveLeft($employee, $cl, 0);
        $this->setLeaveLeft($employee, $ml, 1);

        $html = $this->get(route('attendance.quick', ['month' => self::MONTH]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-qa-earned[^>]*aria-label="EL days of Quick Test"(?![^>]*disabled)/', $html);
        $this->assertMatchesRegularExpression('/aria-label="CL days of Quick Test"[^>]*disabled/', $html);

        $this->save($employee, ['absent' => 0, 'leave' => [$el->id => 2]])->assertStatus(422);
        $this->assertSame(0, $this->entries($employee, PayrollConstants::ATTENDANCE_LEAVE));

        $this->save($employee, ['absent' => 0, 'leave' => [$el->id => 1]])->assertOk();
        $this->assertSame(1, $this->entries($employee, PayrollConstants::ATTENDANCE_LEAVE, $ml->id));
    }

    public function test_extra_leave_needs_a_reason(): void
    {
        $employee = $this->employee();
        $el = LeaveType::where('code', 'EL')->firstOrFail();
        $before = $this->row($employee)['balance'][$el->id];

        $this->postJson(route('leaves.extra.store'), ['employee_id' => $employee->id, 'leave_type_id' => $el->id, 'year' => 2025, 'days' => 2], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->assertEquals($before, $this->row($employee)['balance'][$el->id]);

        $this->post(route('leaves.extra.store'), ['employee_id' => $employee->id, 'leave_type_id' => $el->id, 'year' => 2025, 'days' => 2, 'reason' => 'Long service'])->assertSessionHasNoErrors();
        $this->assertEquals($before + 2, $this->row($employee)['balance'][$el->id]);
    }

    public function test_one_wrong_row_does_not_stop_the_others(): void
    {
        $good = $this->employee();
        $bad = $good->replicate(['serial_no']);
        $bad->employee_code = 'QA02';
        $bad->name = 'Wrong Row';
        $bad->save();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $tooMuch = $this->row($bad)['balance'][$cl->id] + 1;

        $response = $this->postJson(route('attendance.quick.save'), [
            'month' => self::MONTH,
            'rows_json' => json_encode([$good->id => ['absent' => 2, 'leave' => []], $bad->id => ['absent' => 0, 'leave' => [$cl->id => $tooMuch]]]),
        ], ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422);
        $this->assertStringContainsString('Wrong Row', $response->json('message'));
        $this->assertStringContainsString('1 others saved', $response->json('message'));

        $this->assertSame(2, $this->entries($good, PayrollConstants::ATTENDANCE_ABSENT));
        $this->assertSame(0, AttendanceEntry::where('employee_id', $bad->id)->whereBetween('attendance_date', ['2025-07-01', '2025-07-31'])->count());
    }

    public function test_save_during_a_running_save_takes_only_changed_rows(): void
    {
        $employee = $this->employee();
        $task = \App\Models\BackgroundTask::create(['user_id' => auth()->id(), 'type' => \App\Models\BackgroundTask::TYPE_QUICK_ATTENDANCE, 'label' => 'x',
            'status' => \App\Models\BackgroundTask::RUNNING, 'message' => 'x', 'payload' => ['month' => self::MONTH]]);

        $this->get(route('attendance.quick', ['month' => self::MONTH]))->assertOk()->assertSee(__('messages.attendance.quick_busy'));
        // A row only sent because it is not marked yet holds old numbers: left out.
        $this->save($employee, ['absent' => 2, 'leave' => []])->assertOk();
        $this->assertSame(0, $this->entries($employee, PayrollConstants::ATTENDANCE_ABSENT));

        // A row changed (e.g. fixed after an error) does not wait.
        $this->save($employee, ['absent' => 2, 'leave' => [], 'dirty' => true])->assertOk();
        $this->assertSame(2, $this->entries($employee, PayrollConstants::ATTENDANCE_ABSENT));
        $task->update(['status' => \App\Models\BackgroundTask::DONE]);
    }

    public function test_salary_checklist_follows_the_employee_category(): void
    {
        $office = \App\Models\EmployeeCategory::create(['code' => 'QOF', 'name' => 'QA Office', 'status' => 1]);
        $field = \App\Models\EmployeeCategory::create(['code' => 'QFL', 'name' => 'QA Field', 'status' => 1]);
        $inOffice = $this->employee();
        $inOffice->update(['employee_category_id' => $office->id]);
        $inField = Employee::create(['company_id' => $inOffice->company_id, 'employee_code' => 'QA03', 'name' => 'Field No Salary', 'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $field->id]);

        $this->get(route('payroll.index', ['month' => self::MONTH, 'cat' => [$office->id]]))->assertOk()
            ->assertViewHas('checklist', function ($list) use ($inField) {
                return ! $list['missing_salary']->contains('id', $inField->id) && $list['eligible_count'] === 1 && $list['unmarked']->count() === 1;
            })
            ->assertViewHas('readiness', function ($all) use ($inField) {
                return $all['missing_salary']->contains('id', $inField->id);
            });
        $this->get(route('payroll.index', ['month' => self::MONTH, 'cat' => [$field->id]]))->assertOk()
            ->assertViewHas('checklist', function ($list) use ($inField) {
                return $list['missing_salary']->contains('id', $inField->id) && $list['eligible_count'] === 1;
            });
    }

    public function test_half_absent_cuts_half_a_day(): void
    {
        $employee = $this->employee();
        $days = count($this->row($employee)['days']['working_dates']);

        // 1.5 absent: one whole absent day + one half absent day (its other half worked).
        $this->save($employee, ['absent' => 1.5, 'leave' => []])->assertOk();
        $this->assertSame(2, $this->entries($employee, PayrollConstants::ATTENDANCE_ABSENT));
        $this->assertSame(1, AttendanceEntry::where('employee_id', $employee->id)->where('status', PayrollConstants::ATTENDANCE_ABSENT)->where('leave_day_part', 'first_half')->count());
        $this->assertSame($days - 2, $this->entries($employee, PayrollConstants::ATTENDANCE_PRESENT));
        $row = $this->row($employee);
        $this->assertEquals(1.5, $row['absent']);
        $this->assertEquals($days - 1.5, $row['present']);

        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $payroll = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->assertEqualsWithDelta($row['days']['salary_days'] - 1.5, (float) $payroll->payable_days, 0.001);
        $this->assertEqualsWithDelta(1.5, (float) $payroll->absent_days, 0.001);
        // Of 31,000 (no PF / ESIC here) only the days worked are paid, half a day counted.
        $this->assertEqualsWithDelta(31000 * ($row['days']['salary_days'] - 1.5) / $row['days']['salary_days'], (float) $payroll->net_pay, 1);
    }

    public function test_half_absent_changes_to_whole_days_and_back(): void
    {
        $employee = $this->employee();
        $half = function () use ($employee) {
            return AttendanceEntry::where('employee_id', $employee->id)->where('status', PayrollConstants::ATTENDANCE_ABSENT)->where('leave_day_part', 'first_half')->count();
        };

        $this->save($employee, ['absent' => 2, 'leave' => []])->assertOk();
        $this->assertSame(0, $half());
        $this->save($employee, ['absent' => 1.5, 'leave' => []])->assertOk();
        $this->assertSame(2, $this->entries($employee, PayrollConstants::ATTENDANCE_ABSENT));
        $this->assertSame(1, $half());
        $this->save($employee, ['absent' => 2, 'leave' => []])->assertOk();
        $this->assertSame(2, $this->entries($employee, PayrollConstants::ATTENDANCE_ABSENT));
        $this->assertSame(0, $half());
        $this->assertEquals(2, $this->row($employee)['absent']);
    }

    public function test_sheet_save_and_page_keep_the_half_absent_day(): void
    {
        $employee = $this->employee();
        $this->save($employee, ['absent' => 0.5, 'leave' => []])->assertOk();
        $entry = AttendanceEntry::where('employee_id', $employee->id)->where('status', PayrollConstants::ATTENDANCE_ABSENT)->firstOrFail();
        $date = \Carbon\Carbon::parse($entry->attendance_date)->toDateString();

        $this->get(route('attendance.index', ['month' => self::MONTH]))->assertOk()->assertSee('data-half-absent', false);

        app(\App\Repositories\AttendanceRepository::class)->saveMonthlySheet(self::MONTH, [$employee->id => [$date => 'absent']], [], []);
        $this->assertSame('first_half', $entry->fresh()->leave_day_part);

        // Changed to present on the sheet: a normal present day.
        app(\App\Repositories\AttendanceRepository::class)->saveMonthlySheet(self::MONTH, [$employee->id => [$date => 'present']], [], []);
        $this->assertSame(PayrollConstants::ATTENDANCE_PRESENT, (int) $entry->fresh()->status);
        $this->assertNull($entry->fresh()->leave_day_part);
    }

    public function test_half_absent_needs_a_working_day(): void
    {
        $employee = $this->employee();
        $month = now()->addYear()->format('Y-m');

        $this->postJson(route('attendance.quick.save'), [
            'month' => $month,
            'rows_json' => json_encode([$employee->id => ['absent' => 1.5, 'leave' => []]]),
        ], ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422);
        $this->assertSame(0, AttendanceEntry::where('employee_id', $employee->id)->count());
    }

    public function test_only_leave_and_absent_are_filled_the_rest_is_present(): void
    {
        $employee = $this->employee();
        $cl = LeaveType::where('code', 'CL')->firstOrFail();
        $days = count($this->row($employee)['days']['working_dates']);

        $html = $this->get(route('attendance.quick', ['month' => self::MONTH]))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-qa-field="present"', $html, 'Present is not typed');
        $this->assertStringNotContainsString('Fill rest as Present', $html);
        // No Present column any more; a tick box per row (all ticked) decides who is saved.
        $this->assertStringNotContainsString('data-qa-present', $html);
        $this->assertStringContainsString('data-qa-pick-all checked', $html);
        $this->assertMatchesRegularExpression('/data-qa-pick\s+checked/', $html);

        // A typed present is ignored: absent 2 + CL 1, every other working day becomes present.
        $this->save($employee, ['present' => 3, 'absent' => 2, 'leave' => [$cl->id => 1]])->assertOk();
        $this->assertSame($days - 3, $this->entries($employee, PayrollConstants::ATTENDANCE_PRESENT));
        $this->assertSame(2, $this->entries($employee, PayrollConstants::ATTENDANCE_ABSENT));
        $row = $this->row($employee);
        $this->assertEquals($days - 3, $row['present']);
        $this->assertEquals($row['days']['salary_days'] - 2, $row['days']['salary_days'] - $row['absent'], 'Payable = month days − absent');

        // Saving the same numbers again changes nothing.
        $this->save($employee, ['absent' => 2, 'leave' => [$cl->id => 1]])->assertOk()->assertJsonPath('message', __('messages.attendance.quick_nothing'));
    }
}
