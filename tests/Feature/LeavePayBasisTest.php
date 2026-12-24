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

/**
 * Days are paid at gross ÷ days in the month; a paid leave day gets the Leave Pay Rule parts
 * (Basic + DA) at ÷ 26. Basic 30,000 in a 30-day month: 1 CL -> 30,153.85; 1 absent -> 29,000.
 */
class LeavePayBasisTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 13, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function salaryWith(int $status, ?int $leaveTypeId = null, float $basic = 30000): PayrollEmployee
    {
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id, 'employee_code' => 'LP' . $status, 'name' => 'Leave Pay ' . $status,
            'joining_date' => '2026-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'pf_rule_id' => null, 'esic_applicable' => false,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2026-01-01', 'basic_monthly' => $basic,
            'da_monthly' => 0, 'other_monthly' => 30000 - $basic, 'income_tax_applicable' => 0,
        ]);
        AttendanceEntry::create([
            'employee_id' => $employee->id, 'attendance_date' => '2026-09-08', 'status' => $status,
            'leave_type_id' => $leaveTypeId, 'leave_day_part' => $leaveTypeId ? 'full' : null,
        ]);
        $this->markAttendance('2026-09');
        $this->post(route('payroll.calculate'), ['period_month' => '2026-09'])->assertSessionHasNoErrors();

        return PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail();
    }

    public function test_paid_leave_day_is_paid_at_the_26_day_rate(): void
    {
        $row = $this->salaryWith(PayrollConstants::ATTENDANCE_LEAVE, LeaveType::where('code', 'CL')->value('id'));

        $this->assertEquals(153.85, (float) $row->items->firstWhere('component_name', 'Leave Pay (leave-day rate)')->amount, '1 × (30,000/26 − 30,000/30)');
        $this->assertEquals(30154.0, (float) $row->net_pay, '30,153.85 paid in whole rupees');
        $this->assertEquals(0.15, (float) $row->round_off);
    }

    public function test_absent_day_is_cut_at_the_month_rate(): void
    {
        $row = $this->salaryWith(PayrollConstants::ATTENDANCE_ABSENT);

        $this->assertNull($row->items->firstWhere('component_name', 'Leave Pay (leave-day rate)'));
        $this->assertEquals(29000.0, (float) $row->net_pay);
    }

    public function test_only_the_rule_parts_get_the_leave_day_rate(): void
    {
        // Basic 20,000 + Other 10,000: only Basic + DA is paid at ÷ 26 on the leave day; Other stays at ÷ 30.
        $row = $this->salaryWith(PayrollConstants::ATTENDANCE_LEAVE, LeaveType::where('code', 'CL')->value('id'), 20000);

        $this->assertEquals(102.56, (float) $row->items->firstWhere('component_name', 'Leave Pay (leave-day rate)')->amount, '1 × (20,000/26 − 20,000/30)');
        $this->assertEquals(30103.0, (float) $row->net_pay, '30,102.56 paid in whole rupees');
    }

    public function test_a_new_rule_applies_from_its_date_and_keeps_older_months(): void
    {
        $old = \App\Models\LeavePayRule::whereNull('effective_to')->firstOrFail();
        $this->postJson(route('payroll-rules.leave-pay.store'), [
            'name' => 'Leave on 25 days', 'day_basis' => 25, 'wage_basis_id' => $old->wage_basis_id, 'effective_from' => '2026-10-01',
        ], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->assertSame('2026-09-30', $old->fresh()->effective_to->toDateString(), 'The open rule ends the day before');
        $september = \App\Models\LeavePayRule::forMonth(Carbon::create(2026, 9, 1), Carbon::create(2026, 9, 30));
        $october = \App\Models\LeavePayRule::forMonth(Carbon::create(2026, 10, 1), Carbon::create(2026, 10, 31));
        $this->assertSame($old->id, $september->id);
        $this->assertSame(25, $october->day_basis);

        $row = $this->salaryWith(PayrollConstants::ATTENDANCE_LEAVE, LeaveType::where('code', 'CL')->value('id'));
        $this->assertEquals(153.85, (float) $row->items->firstWhere('component_name', 'Leave Pay (leave-day rate)')->amount, 'September still on ÷ 26');
    }

    public function test_category_switches_stop_leave_rule_pf_and_esic_for_its_employees(): void
    {
        $row = $this->salaryWith(PayrollConstants::ATTENDANCE_LEAVE, LeaveType::where('code', 'CL')->value('id'));
        $employee = $row->employee;
        $pfRule = \App\Models\StatutoryPayrollRule::defaultPfRule();
        $employee->forceFill(['pf_rule_id' => $pfRule->id, 'pf_applicable' => true, 'esic_applicable' => true])->save();
        $category = \App\Models\EmployeeCategory::create(['code' => 'FLD', 'name' => 'Field Test', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->assertTrue($category->fresh()->pf_applicable, 'A new category has every switch on');
        $employee->update(['employee_category_id' => $category->id]);
        $leavePay = function () use ($row) {
            return optional($row->fresh('items')->items->firstWhere('component_name', 'Leave Pay (leave-day rate)'))->amount;
        };
        $pf = function () use ($row) {
            return (float) optional($row->fresh('items')->items->firstWhere('component_name', 'Employee PF'))->amount;
        };
        app(\App\Repositories\PayrollRunRepository::class)->recalculateEmployee($row);
        $this->assertEquals(153.85, (float) $leavePay(), 'All switches on: as before');
        $this->assertGreaterThan(0, $pf());

        // Switched off in Employee Categories: the draft follows at once (no Recalculate needed).
        $this->putJson(route('employee-categories.update', $category->id), [
            'code' => 'FLD', 'name' => 'Field Test', 'status' => PayrollConstants::STATUS_ACTIVE,
            'leave_pay_rule' => 0, 'pf_applicable' => 0, 'esic_applicable' => 0,
        ], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertNull($leavePay(), 'Leave paid on the month\'s days');
        $this->assertSame(0.0, $pf(), 'No PF for the category');
        $this->assertFalse((bool) $row->fresh()->pf_applicable_snapshot);
        $this->assertFalse((bool) $row->fresh()->esic_applicable_snapshot);
        $this->assertEquals(30000.0, (float) $row->fresh()->net_pay, '1 CL at ÷ 30 like any day: full 30,000');
        // The employee forms get the switches (PF / ESIC shown locked to "No"), the employee's page says why.
        $this->assertStringContainsString('"' . $category->id . '":{"name":"Field Test","pf":false,"esic":false}', $this->get(route('employees.index'))->getContent());
        $this->assertStringContainsString('"' . $category->id . '":{"name":"Field Test","pf":false,"esic":false}', $this->get(route('employees.quick'))->getContent());
        $this->get(route('employees.history', $employee))->assertSee('PF No (category)')->assertSee('ESIC No (category)');
        $this->assertSame($pfRule->id, (int) $employee->fresh()->pf_rule_id, 'The employee\'s own PF type is kept underneath');
        $list = $this->getJson(route('tables.rows', ['table' => 'employee_categories', 'search' => 'Field Test']))->json('html');
        $this->assertStringContainsString('text-decoration-line-through', $list, 'Off switches shown struck out');

        // A transferred salary stays as paid when a switch changes again.
        $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();
        $category->update(['pf_applicable' => true]);
        app(\App\Support\PayrollSync::class)->flush();
        $this->assertSame(0.0, $pf());
    }

    public function test_payslip_shows_each_part_as_earned(): void
    {
        // 1 CL: the leave-day pay sits in Basic (the rule's part); Other is by calendar days.
        $leave = $this->salaryWith(PayrollConstants::ATTENDANCE_LEAVE, LeaveType::where('code', 'CL')->value('id'), 20000);
        // No DA in this salary: no DA line.
        $this->assertSame([['Basic', 20102.56], ['Other', 10000.0]], $leave->load('run.period')->payslipEarnings()['lines']);

        // 1 absent day: every part is cut by a day, and no separate deduction line is needed.
        $absent = $this->salaryWith(PayrollConstants::ATTENDANCE_ABSENT, null, 20000);
        $earned = $absent->load('run.period')->payslipEarnings();
        $this->assertSame([['Basic', 19333.33], ['Other', 9666.67]], $earned['lines']);
        $this->assertEquals(29000.0, $earned['total']);
    }
}
