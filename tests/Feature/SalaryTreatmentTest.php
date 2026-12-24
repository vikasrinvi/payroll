<?php

namespace Tests\Feature;

use App\Models\PayrollComponent;
use App\Models\SalaryTreatment;
use App\Models\StatutoryPayrollRule;
use App\Models\User;
use App\Support\Percent;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Salary treatment master ("+" in the rule form) and rates typed as 12% or 0.12. */
class SalaryTreatmentTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    public function test_plus_creates_a_treatment_and_a_rule_takes_its_effect(): void
    {
        $this->postJson(route('payroll-components.salary-treatments.store'), [
            'code' => 'advance_recovery', 'name' => 'Advance Recovery', 'effect' => 'employee_deduction', 'quick' => 1,
        ])->assertOk()->assertJsonPath('option.text', 'Advance Recovery');
        $treatment = SalaryTreatment::where('code', 'advance_recovery')->firstOrFail();

        $this->post(route('payroll-components.store'), [
            'code' => 'advance', 'name' => 'Advance', 'component_type' => 'deduction', 'salary_treatment_id' => $treatment->id,
            'calculation_type' => 'fixed', 'amount' => 500, 'sequence' => 160, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $component = PayrollComponent::where('code', 'advance')->firstOrFail();
        $this->assertSame('employee_deduction', $component->pay_treatment, 'Payroll uses the effect');

        // Changing the treatment's effect moves the lines that use it.
        $this->put(route('payroll-components.salary-treatments.update', $treatment), ['code' => 'advance_recovery', 'name' => 'Advance Recovery', 'effect' => 'ctc_deduction'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ctc_deduction', $component->fresh()->pay_treatment);

        // In use: cannot be removed.
        $this->delete(route('payroll-components.salary-treatments.destroy', $treatment))->assertSessionHasErrors('salary_treatment');

        $this->get(route('payroll-components.index'))->assertOk()->assertSee('Advance Recovery')->assertSee('data-quick-add="salary_treatment"', false);
    }

    public function test_rates_take_a_percent_or_a_decimal(): void
    {
        $this->assertSame(0.12, Percent::parse('12%'));
        $this->assertSame(0.12, Percent::parse('0.12'));
        $this->assertSame(0.0075, Percent::parse('0.75%'));
        $this->assertSame('12%', Percent::show(0.12));

        $base = ['rule_type' => 'esic', 'name' => 'ESIC Percent Test', 'effective_from' => '2030-01-01', 'wage_basis_id' => \App\Models\WageBasis::where('code', 'gross')->value('id'), 'wage_ceiling' => 21000, 'status' => 0]; // inactive: the live ESIC rule covers these dates
        $this->post(route('payroll-rules.store'), $base + ['employee_rate' => '0.75%', 'employer_rate' => '0.0325', 'pension_rate' => '0%'])->assertSessionHasNoErrors();
        $rule = StatutoryPayrollRule::where('name', 'ESIC Percent Test')->firstOrFail();
        $this->assertEquals(0.0075, (float) $rule->employee_rate);
        $this->assertEquals(0.0325, (float) $rule->employer_rate);

        $this->post(route('payroll-rules.store'), ['name' => 'ESIC Bad Rate'] + $base + ['employee_rate' => '75'])->assertSessionHasErrors('employee_rate');
    }
}
