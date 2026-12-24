<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\LeaveAdjustment;
use App\Models\LeaveType;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Repositories\QuickAttendanceRepository;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Medical Leave (ML), Comp Off (CO) and extra leave given to one employee. */
class ExtraLeaveTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 8, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        // Comp Off is given from this page, so it must be switched on (hidden by default).
        app(\App\Repositories\SettingRepository::class)->save(['show_compensatory_off' => '1']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(): Employee
    {
        return Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => 'XTRA1',
            'name' => 'Extra Person',
            'joining_date' => '2024-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
    }

    private function type(string $code): LeaveType
    {
        return LeaveType::where('code', $code)->firstOrFail();
    }

    private function entitlement(Employee $employee, string $code): float
    {
        return app(AttendanceRepository::class)->paidLeaveEntitlement($employee, $this->type($code), 2025);
    }

    private function give(Employee $employee, string $code, $days)
    {
        return $this->postJson(route('leaves.extra.store'), [
            'employee_id' => $employee->id, 'leave_type_id' => $this->type($code)->id, 'year' => 2025, 'days' => $days, 'reason' => 'Test',
        ], ['X-Requested-With' => 'XMLHttpRequest']);
    }

    public function test_sick_leave_is_now_medical_leave_and_comp_off_exists(): void
    {
        $this->assertSame('Medical Leave', $this->type('ML')->name);
        $this->assertFalse(LeaveType::where('code', 'SL')->exists());
        $co = $this->type('CO');
        $this->assertTrue((bool) $co->is_paid);
        $this->assertSame(0.0, (float) $co->annual_quota);
    }

    public function test_extra_days_add_to_one_employee_only_and_can_be_taken_back(): void
    {
        $employee = $this->employee();
        $other = Employee::where('id', '!=', $employee->id)->firstOrFail();
        $base = $this->entitlement($employee, 'EL');
        $otherBase = $this->entitlement($other, 'EL');

        $this->give($employee, 'EL', 2)->assertOk()->assertJsonPath('message', __('messages.leave.extra_given', ['days' => 2, 'leave' => 'EL', 'name' => 'Extra Person']));
        $this->assertEqualsWithDelta($base + 2, $this->entitlement($employee, 'EL'), 0.001);
        $this->assertEqualsWithDelta($otherBase, $this->entitlement($other, 'EL'), 0.001, 'Others are not affected');

        $this->give($employee, 'EL', -0.5)->assertOk();
        $this->assertEqualsWithDelta($base + 1.5, $this->entitlement($employee, 'EL'), 0.001);

        $balance = app(AttendanceRepository::class)->leaveBalancesForEmployee($employee, 2025)->first(function ($row) {
            return $row['type']->code === 'EL';
        });
        $this->assertEqualsWithDelta(1.5, $balance['extra'], 0.001);
        $this->assertEqualsWithDelta($base, $balance['base'] + $balance['carried'], 0.001);

        // Removing an entry gives the days back.
        $minus = LeaveAdjustment::where('employee_id', $employee->id)->where('days', '<', 0)->firstOrFail();
        $this->deleteJson(route('leaves.extra.destroy', $minus), [], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertEqualsWithDelta($base + 2, $this->entitlement($employee, 'EL'), 0.001);

        $this->get(route('leaves.extra', ['employee' => $employee->id, 'year' => 2025]))->assertOk()->assertSee('Extra Person');
    }

    public function test_comp_off_is_used_first_and_limited_to_days_given(): void
    {
        $employee = $this->employee();
        $co = $this->type('CO');
        $this->assertSame(0.0, $this->entitlement($employee, 'CO'), 'No Comp Off until it is given');

        $this->give($employee, 'CO', 1)->assertOk();

        // Quick attendance shows the Comp Off balance and allows just that.
        $row = app(QuickAttendanceRepository::class)->sheet('2025-07')['rows']->first(function ($row) use ($employee) {
            return $row['employee']->id === $employee->id;
        });
        $this->assertEqualsWithDelta(1.0, $row['balance'][$co->id], 0.001);

        // A leave marked without a type takes the Comp Off first.
        $this->post(route('attendance.store'), [
            'employee_id' => $employee->id, 'attendance_date' => '2025-07-15', 'status' => PayrollConstants::ATTENDANCE_LEAVE,
        ])->assertSessionHasNoErrors();
        $this->assertSame($co->id, (int) AttendanceEntry::where('employee_id', $employee->id)->value('leave_type_id'));
    }

    public function test_wrong_extra_leave_is_refused(): void
    {
        $employee = $this->employee();
        $this->give($employee, 'EL', 0)->assertStatus(422)->assertJsonValidationErrors('days');
        $this->give($employee, 'LOP', 1)->assertStatus(422)->assertJsonValidationErrors('leave_type_id');
    }

    public function test_unused_earned_leave_carries_into_next_year_but_casual_leave_does_not(): void
    {
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => 'CARRY1',
            'name' => 'Carry Person',
            'joining_date' => '2023-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
        foreach (['2024-03-05', '2024-03-06', '2024-03-07'] as $date) {
            AttendanceEntry::create([
                'employee_id' => $employee->id, 'attendance_date' => $date, 'status' => PayrollConstants::ATTENDANCE_LEAVE,
                'leave_type_id' => $this->type('EL')->id, 'leave_day_part' => 'full',
            ]);
        }
        config(['payroll.payroll_rules.leave_policy.carry_forward_start_year' => 2023]);
        $repo = app(AttendanceRepository::class);
        $el = $this->type('EL');

        // 2023: EL starts after 6 months probation -> 7.5; all unused, so 2024 = 15 + 7.5.
        $this->assertEqualsWithDelta(7.5, $repo->paidLeaveEntitlement($employee, $el, 2023), 0.001);
        $this->assertEqualsWithDelta(22.5, $repo->paidLeaveEntitlement($employee, $el, 2024), 0.001);
        // 2024: 3 used -> 19.5 carried; 2025 = 15 + 19.5.
        $this->assertEqualsWithDelta(19.5, $repo->carriedForward($employee, $el, 2025), 0.001);
        $this->assertEqualsWithDelta(34.5, $repo->paidLeaveEntitlement($employee, $el, 2025), 0.001);

        // CL starts fresh every year.
        $cl = $this->type('CL');
        $this->assertSame(0.0, $repo->carriedForward($employee, $cl, 2025));
        $this->assertEqualsWithDelta((float) $cl->annual_quota, $repo->paidLeaveEntitlement($employee, $cl, 2025), 0.001);

        // Years before the app was used are not counted as unused leave.
        config(['payroll.payroll_rules.leave_policy.carry_forward_start_year' => 2024]);
        $fromAppStart = new AttendanceRepository(app(\App\Repositories\OrganizationRepository::class));
        $this->assertEqualsWithDelta(15.0, $fromAppStart->paidLeaveEntitlement($employee, $el, 2024), 0.001);
        $this->assertEqualsWithDelta(27.0, $fromAppStart->paidLeaveEntitlement($employee, $el, 2025), 0.001);

        // A cap on carry forward, when set.
        config(['payroll.payroll_rules.leave_policy.carry_forward_start_year' => 2023, 'payroll.payroll_rules.leave_policy.carry_forward_max_days' => 10]);
        $capped = new AttendanceRepository(app(\App\Repositories\OrganizationRepository::class));
        $this->assertEqualsWithDelta(25.0, $capped->paidLeaveEntitlement($employee, $el, 2025), 0.001);
    }}
