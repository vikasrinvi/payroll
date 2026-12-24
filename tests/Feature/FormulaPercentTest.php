<?php

namespace Tests\Feature;

use App\Models\PayrollComponent;
use App\Models\User;
use App\Services\PayrollFormulaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Formulas take a percent (gross * 2%) or a decimal (gross * 0.02); wrong formulas are stopped on save. */
class FormulaPercentTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    public function test_percent_and_decimal_give_the_same_amount(): void
    {
        $formulas = app(PayrollFormulaService::class);
        $vars = ['gross' => 20000, 'basic' => 10000, 'da' => 1000];

        $this->assertSame(400.0, $formulas->evaluate('gross * 2%', $vars));
        $this->assertSame(400.0, $formulas->evaluate('gross * 0.02', $vars));
        $this->assertSame(4000.0, $formulas->evaluate('gross * 0.2', $vars), '0.2 is 20%');
        $this->assertSame(1320.0, $formulas->evaluate('(basic + da) * 12%', $vars));
        $this->assertSame(75.0, $formulas->evaluate('basic * 0.75%', $vars));
    }

    private function rule(string $formula)
    {
        return $this->post(route('payroll-components.store'), [
            'code' => 'pct_test', 'name' => 'Percent Test', 'component_type' => 'deduction', 'pay_treatment' => 'employee_deduction',
            'calculation_type' => 'formula', 'formula' => $formula, 'amount' => 0, 'sequence' => 160, 'is_active' => 1,
        ]);
    }

    public function test_a_wrong_formula_is_stopped_on_save(): void
    {
        $this->rule('ctc * 2%')->assertSessionHasErrors('formula');
        $this->rule('gross * %')->assertSessionHasErrors('formula');
        $this->rule('gross * (2%')->assertSessionHasErrors('formula');
        $this->assertNull(PayrollComponent::where('code', 'pct_test')->first());

        $this->rule('gross * 2%')->assertSessionHasNoErrors();
        $this->assertSame('gross * 2%', PayrollComponent::where('code', 'pct_test')->value('formula'), 'Saved as written');
    }

    public function test_preview_explains_the_formula_with_a_sample_amount(): void
    {
        $this->getJson(route('payroll-components.formula-preview', ['formula' => 'gross * 2%']))
            ->assertOk()->assertJsonPath('ok', true)
            ->assertJsonFragment(['message' => 'Gross salary × 2% · ' . __('messages.formula.example', ['amount' => '400.00'])]);

        $this->getJson(route('payroll-components.formula-preview', ['formula' => 'ctc * 2%']))
            ->assertOk()->assertJsonPath('ok', false);
    }
}
