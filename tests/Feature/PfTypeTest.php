<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\StatutoryPayrollRule;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** PF type is chosen on the employee: no PF, 12% up to 15,000 / 25,000, or 12% on the full Basic + DA. */
class PfTypeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // "Up to 15,000" chosen as its own PF type: that rule stays open, so it covers the month (a dated rule hands over to the next one).
        \App\Models\StatutoryPayrollRule::where('rule_type', 'pf')->where('wage_ceiling', 15000)->update(['effective_to' => null]);
        Carbon::setTestNow(Carbon::create(2026, 10, 13, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rule(float $ceiling): StatutoryPayrollRule
    {
        return StatutoryPayrollRule::where('rule_type', 'pf')->where('wage_ceiling', $ceiling)->where('status', 1)->firstOrFail();
    }

    private function employee(string $code, ?StatutoryPayrollRule $rule): Employee
    {
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => 'PF ' . $code,
            'joining_date' => '2026-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE,
            'pf_rule_id' => optional($rule)->id, 'esic_applicable' => false,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2026-01-01', 'basic_monthly' => 30000, 'income_tax_applicable' => 0,
        ]);

        return $employee;
    }

    private function employeePf(Employee $employee): float
    {
        $row = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail();

        return (float) optional($row->items->firstWhere('component_name', 'Employee PF'))->amount;
    }

    public function test_each_pf_type_cuts_the_right_amount(): void
    {
        $none = $this->employee('PFN', null);
        $upto15 = $this->employee('PF15', $this->rule(15000));
        $upto25 = $this->employee('PF25', $this->rule(25000));
        $full = $this->employee('PFF', $this->rule(0));

        // PF / ESIC are the employee's choice.
        $structure = function (Employee $employee) {
            return \App\Support\SalaryStructure::at($employee->fresh(), \Carbon\Carbon::parse('2026-09-15'));
        };
        $this->assertFalse($structure($none)->pf_applicable);
        $this->assertFalse($structure($full)->esic_applicable);

        $this->markAttendance('2026-09');
        $this->post(route('payroll.calculate'), ['period_month' => '2026-09'])->assertSessionHasNoErrors();

        $this->assertSame(0.0, $this->employeePf($none));
        $this->assertSame(1800.0, $this->employeePf($upto15));
        $this->assertSame(3000.0, $this->employeePf($upto25));
        $this->assertSame(3600.0, $this->employeePf($full), '12% of the full 30,000');
    }

    public function test_changing_the_employee_pf_type_updates_the_running_salary(): void
    {
        $employee = $this->employee('PFX', $this->rule(25000));
        $employee->update(['pf_rule_id' => $this->rule(0)->id]);

        $salary = function () use ($employee) {
            return \App\Support\SalaryStructure::at($employee->fresh(), \Carbon\Carbon::parse('2026-09-15'));
        };
        $this->assertSame($this->rule(0)->id, (int) $salary()->pf_rule_id);
        $this->assertTrue($salary()->pf_applicable);

        $employee->update(['pf_rule_id' => null]);
        $this->assertFalse($salary()->pf_applicable);
        $this->assertFalse($employee->fresh()->pf_applicable);

        $this->assertSame('12% on Basic + DA (no limit)', $this->rule(0)->pfLabel());
        $this->assertSame('12% on Basic + DA up to ₹25,000 (max ₹3,000)', $this->rule(25000)->pfLabel());
    }

    public function test_pf_on_the_full_ctc(): void
    {
        $rule = StatutoryPayrollRule::where('rule_type', 'pf')->where('wage_basis', 'ctc')->firstOrFail();
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id, 'employee_code' => 'PFC', 'name' => 'PF on CTC',
            'joining_date' => '2026-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'pf_rule_id' => $rule->id, 'esic_applicable' => false,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2026-01-01', 'basic_monthly' => 30000, 'income_tax_applicable' => 0,
        ]);
        $this->markAttendance('2026-09');
        $this->post(route('payroll.calculate'), ['period_month' => '2026-09'])->assertSessionHasNoErrors();

        // CTC is not kept in Salary Master any more: Total CTC is the gross.
        $this->assertSame(3600.0, $this->employeePf($employee), '12% of the CTC (= gross 30,000)');
        $this->assertSame('12% on Total CTC (no limit)', $rule->pfLabel());
    }
}
