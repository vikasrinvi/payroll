<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Walks one employee through the whole monthly cycle, in the same order HR uses
 * the menu: employee -> salary master -> holiday -> attendance -> leave ->
 * generate salary -> release -> payslip / reports -> employee login.
 *
 * Runs against the seeded test database (see phpunit.xml) inside a transaction.
 */
class PayrollFlowTest extends TestCase
{
    use DatabaseTransactions;

    private const MONTH = '2025-09';

    protected function setUp(): void
    {
        parent::setUp();
        // September 2025 must be a completed month for salary generation.
        Carbon::setTestNow(Carbon::create(2025, 10, 8, 10));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_full_monthly_payroll_cycle(): void
    {
        $admin = User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
        $this->actingAs($admin);

        // 1. Employee
        $this->post(route('employees.store'), [
            'employee_code' => 'FLOW01',
            'employee_category_id' => $this->defaultCategoryId(),
            'name' => 'Flow Tester',
            'email' => 'flow.tester@example.test',
            'joining_date' => '2025-09-01',
            'department_id' => optional(Department::first())->id,
            'designation' => 'Tester',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $employee = Employee::where('employee_code', 'FLOW01')->firstOrFail();

        // Without a salary master the register must explain why salary is missing.
        $this->get(route('payroll.index', ['month' => self::MONTH]))
            ->assertOk()
            ->assertSee('FLOW01');

        // 2. Salary master
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-09-01', ['basic' => 12000, 'da' => 3000, 'other' => 10000]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(3, $employee->salaryRates()->count(), 'Basic, DA and Other');

        // 3. Holiday on Tuesday 16 Sep 2025
        $this->post(route('holidays.store'), [
            'holiday_date' => '2025-09-16',
            'name' => 'Flow Holiday',
            'type' => 'company',
            'status' => PayrollConstants::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors()->assertRedirect();

        // 4. Leave: Casual Leave 11-12 Sep (Thu-Fri), approved by HR
        $casualLeave = LeaveType::where('code', 'CL')->firstOrFail();
        $this->post(route('leaves.requests.store'), [
            'employee_id' => $employee->id,
            'leave_type_id' => $casualLeave->id,
            'start_date' => '2025-09-11',
            'end_date' => '2025-09-12',
            'reason' => 'Flow test',
            'status' => PayrollConstants::LEAVE_PENDING,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $leave = LeaveRequest::where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame(0, AttendanceEntry::where('employee_id', $employee->id)
            ->where('status', PayrollConstants::ATTENDANCE_LEAVE)->count(), 'Pending leave must not touch attendance');

        $this->put(route('leaves.requests.status', $leave), ['status' => PayrollConstants::LEAVE_APPROVED])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, AttendanceEntry::where('employee_id', $employee->id)
            ->where('status', PayrollConstants::ATTENDANCE_LEAVE)->count());

        // 5. Monthly attendance sheet: present everywhere except absent on 3 and 4 Sep.
        $statuses = [];
        for ($date = Carbon::create(2025, 9, 1); $date->month === 9; $date->addDay()) {
            $key = $date->toDateString();
            if ($date->isSunday() || $key === '2025-09-16') {
                continue;
            }
            $statuses[$key] = in_array($key, ['2025-09-03', '2025-09-04'], true) ? 'absent' : 'present';
            if (in_array($key, ['2025-09-11', '2025-09-12'], true)) {
                $statuses[$key] = 'leave';
            }
        }
        $this->post(route('attendance.bulk'), [
            'month' => self::MONTH,
            'status' => [$employee->id => $statuses],
            'leave_type' => [$employee->id => ['2025-09-11' => $casualLeave->id, '2025-09-12' => $casualLeave->id]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(PayrollConstants::ATTENDANCE_HOLIDAY, (int) AttendanceEntry::where('employee_id', $employee->id)
            ->whereDate('attendance_date', '2025-09-16')->value('status'));

        // Saving the sheet must not turn other employees' blank days into "absent".
        $otherEmployee = Employee::whereIn('status', PayrollConstants::workingEmployeeStatuses())
            ->where('id', '!=', $employee->id)
            ->whereDate('joining_date', '<=', '2025-09-01')
            ->first();
        if ($otherEmployee) {
            $this->assertSame(0, AttendanceEntry::where('employee_id', $otherEmployee->id)
                ->whereBetween('attendance_date', ['2025-09-01', '2025-09-30'])
                ->where('status', PayrollConstants::ATTENDANCE_ABSENT)
                ->count(), 'Blank days of other employees must stay unmarked');
        }

        // 6. Generate salary
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])
            ->assertSessionHasNoErrors()->assertRedirect();

        $payroll = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail();
        $items = $payroll->items->pluck('amount', 'component_name')->map(function ($amount) {
            return (float) $amount;
        });

        // Calendar basis: Sep 2025 has 30 days -> 25,000 / 30 = 833.33 per day.
        // Leave Pay Rule: the 2 CL days get Basic + DA (15,000) at ÷ 26 instead of ÷ 30: 2 × (576.92 − 500) = 153.85 more.
        $this->assertEquals(153.85, $items['Leave Pay (leave-day rate)'] ?? 0);
        $this->assertEquals(25153.85, (float) $payroll->gross_pay);
        $this->assertEquals(1666.67, $items['Leave/Attendance Deduction'] ?? 0, '2 absent days must be deducted; paid leave must not');
        $this->assertEquals(28.0, (float) $payroll->payable_days, '30 days - 2 absent; Sundays, holiday and paid leave are paid');
        $this->assertArrayHasKey('Employee PF', $items->all());
        // Net is paid in whole rupees; the paise go to round_off.
        $exact = round((float) $payroll->gross_pay - (float) $payroll->total_deductions, 2);
        $this->assertEquals(round($exact), (float) $payroll->net_pay);
        $this->assertEquals(round(round($exact) - $exact, 2), (float) $payroll->round_off);

        // Generating again must not duplicate the employee, and updates the same record.
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertRedirect();
        $this->assertSame(1, PayrollEmployee::where('employee_id', $employee->id)->count());
        $this->assertSame($payroll->id, PayrollEmployee::where('employee_id', $employee->id)->value('id'));

        // 7. Transfer salary -> payslip available
        $this->put(route('payroll.employees.settle', $payroll))->assertRedirect();
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $payroll->fresh()->status);

        // Released salary is locked: regenerating keeps it untouched.
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertRedirect();
        $this->assertSame(PayrollConstants::PAYROLL_PAID, PayrollEmployee::where('employee_id', $employee->id)->value('status'));

        // 8. Reports and history pages
        $this->get(route('payroll-reports.export', ['report_type' => 'salary_register', 'month' => self::MONTH]))
            ->assertOk();
        $this->get(route('employees.history', ['employee' => $employee, 'month' => self::MONTH]))->assertOk();
        $this->get(route('dashboard'))->assertOk();

        // 9. Employee login sees own released payslip (once the Employee Login section is given to the employee role)
        // The login gets a role of the employee's own category, with the Employee Login section.
        $loginRole = \App\Models\Role::create(['code' => 'flow_employee', 'name' => 'Employee', 'status' => 1,
            'employee_category_id' => $employee->fresh()->employee_category_id]);
        app(\App\Repositories\RbacRepository::class)->setExplicitPermissions($loginRole, true);
        $this->post(route('employees.login', $employee), [
            'password' => 'flow-pass-123',
            'password_confirmation' => 'flow-pass-123',
            'role_id' => $loginRole->id,
        ])->assertSessionHasNoErrors();
        $employeeUser = $employee->fresh()->user;
        $this->assertNotNull($employeeUser);

        $this->actingAs($employeeUser)
            ->get(route('self-service.index', ['month' => self::MONTH]))
            ->assertOk()
            ->assertSee('Payslip', false);
    }

    public function test_mid_month_joiner_is_paid_for_calendar_days_and_auto_leave_uses_casual_leave(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        // Joins Monday 22 Sep 2025 -> 22..30 = 9 calendar days, Sunday 28 included.
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id, 'employee_code' => 'JOIN21', 'name' => 'Mid Month',
            'joining_date' => '2025-09-22', 'status' => PayrollConstants::EMPLOYEE_PROBATION,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2025-09-22', 'gross_monthly' => 30000,
            'basic_monthly' => 18000, 'other_monthly' => 12000, 'pf_applicable' => true,
            'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE,
        ]);

        // Leave on 24 Sep marked without a type: probation has no EL, so it must book Casual Leave.
        $statuses = [];
        for ($day = 22; $day <= 30; $day++) {
            $date = sprintf('2025-09-%02d', $day);
            if (Carbon::parse($date)->isSunday()) {
                continue;
            }
            $statuses[$date] = $day === 24 ? 'leave' : 'present';
        }
        $this->post(route('attendance.bulk'), ['month' => self::MONTH, 'status' => [$employee->id => $statuses]])
            ->assertSessionHasNoErrors();
        $this->assertSame('CL', AttendanceEntry::where('employee_id', $employee->id)
            ->whereDate('attendance_date', '2025-09-24')->first()->leaveType->code);

        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $payroll = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail();

        $this->assertEquals(9.0, (float) $payroll->payable_days, '22–30 Sep including Sunday 28 and the paid leave');
        $this->assertEquals(21.0, (float) $payroll->lop_days, '1–21 Sep before joining, Sundays included');
        $this->assertEquals(21000.0, (float) $payroll->items->firstWhere('component_name', 'Before Joining Days (Not Payable)')->amount, '30,000 / 30 x 21');
        $this->assertEquals(659.0, (float) $payroll->items->firstWhere('component_name', 'Employee PF')->amount, '(18,000 x 9/30 + 1 leave day x 18,000 x (1/26 - 1/30)) x 12% = 659.08, PF in whole rupees');
    }

    public function test_leave_days_skip_sundays_and_overlapping_leave_is_rejected(): void
    {
        $admin = User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
        // Own employee who joined before these dates (leave cannot start before joining).
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => 'LVSUN1',
            'name' => 'Leave Sunday',
            'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
        $leaveType = LeaveType::where('code', 'CL')->firstOrFail();
        $this->actingAs($admin);

        // Sat 6 Sep 2025 -> Mon 8 Sep 2025 includes Sunday 7 Sep: only 2 leave days.
        $this->post(route('leaves.requests.store'), [
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2025-09-06',
            'end_date' => '2025-09-08',
            'status' => PayrollConstants::LEAVE_PENDING,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(2.0, (float) LeaveRequest::where('employee_id', $employee->id)
            ->whereDate('start_date', '2025-09-06')->value('days'));

        $this->post(route('leaves.requests.store'), [
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2025-09-08',
            'end_date' => '2025-09-09',
            'status' => PayrollConstants::LEAVE_PENDING,
        ])->assertSessionHasErrors('start_date');

        // A leave covering only a Sunday is pointless.
        $this->post(route('leaves.requests.store'), [
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2025-09-14',
            'end_date' => '2025-09-14',
            'status' => PayrollConstants::LEAVE_PENDING,
        ])->assertSessionHasErrors('start_date');
    }
}
