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

/** Each salary entry chooses its PF rule (e.g. upto 15,000 or 25,000); default is the rule in force today. */
class PfRuleChoiceTest extends TestCase
{
    use DatabaseTransactions;

    private const MONTH = '2026-09';

    protected function setUp(): void
    {
        parent::setUp();
        // "Up to 15,000" chosen as its own PF type: that rule stays open, so it covers the month (a dated rule hands over to the next one).
        \App\Models\StatutoryPayrollRule::where('rule_type', 'pf')->where('wage_ceiling', 15000)->update(['effective_to' => null]);
        Carbon::setTestNow(Carbon::create(2026, 10, 10, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        // Both ceilings available, as at Baidyanath.
        StatutoryPayrollRule::where('rule_type', 'pf')->update(['status' => PayrollConstants::STATUS_ACTIVE]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rule(float $ceiling): StatutoryPayrollRule
    {
        return StatutoryPayrollRule::where('rule_type', 'pf')->where('wage_ceiling', $ceiling)->firstOrFail();
    }

    /** PF and its rule are the employee's choice (Employees form); the salary form has only the amounts. */
    private function salary(Employee $employee, array $extra = [])
    {
        $pf = $extra['pf_applicable'] ?? 1;
        $rule = $pf ? ($extra['pf_rule_id'] ?? (StatutoryPayrollRule::defaultPfRule()->id)) : null;
        $employee->update(['pf_rule_id' => $rule, 'pf_applicable' => (bool) $pf, 'esic_applicable' => false]);

        return $this->post(route('salary-master.store'), $this->salaryForm($employee, '2026-01-01', ['basic' => 20000, 'other' => 20000]));
    }

    private function employee(string $code): Employee
    {
        return Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => $code,
            'name' => 'Pf ' . $code,
            'joining_date' => '2026-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
    }

    public function test_form_lists_active_pf_rules_with_25000_selected(): void
    {
        $html = $this->get(route('salary-master.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-pf-rule-select', $html);
        $this->assertStringContainsString($this->rule(15000)->pfLabel(), $html);
        $this->assertMatchesRegularExpression('/value="' . $this->rule(25000)->id . '"[^>]*selected/', $html);
        $this->assertSame($this->rule(25000)->id, StatutoryPayrollRule::defaultPfRule()->id);
    }

    public function test_chosen_pf_rule_is_saved_and_used_for_salary(): void
    {
        $default = $this->employee('PFR25');
        $lower = $this->employee('PFR15');
        $noPf = $this->employee('PFR00');

        $this->salary($default)->assertSessionHasNoErrors();
        $this->salary($lower, ['pf_rule_id' => $this->rule(15000)->id])->assertSessionHasNoErrors();
        $this->salary($noPf, ['pf_applicable' => 0, 'pf_rule_id' => $this->rule(15000)->id])->assertSessionHasNoErrors();

        $structure = function (Employee $employee) {
            return \App\Support\SalaryStructure::at($employee->fresh(), \Carbon\Carbon::parse('2026-01-15'));
        };
        $this->assertSame($this->rule(25000)->id, (int) $structure($default)->pf_rule_id, 'PF yes without a choice = default rule');
        $this->assertNull($structure($noPf)->pf_rule_id, 'PF no = no rule');

        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $pf = function (Employee $employee) {
            $row = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail();

            return (float) optional($row->items->firstWhere('component_name', 'Employee PF'))->amount;
        };

        // Basic 20,000 for the full month: 12% of 20,000 with the 25,000 rule, 12% of 15,000 with the 15,000 rule.
        $this->assertEqualsWithDelta(2400, $pf($default), 0.01);
        $this->assertEqualsWithDelta(1800, $pf($lower), 0.01);
        $this->assertSame(0.0, $pf($noPf));
    }
}
