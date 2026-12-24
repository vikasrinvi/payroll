<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\SalaryHead;
use App\Models\StatutoryPayrollRule;
use App\Models\User;
use App\Models\WageBasis;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Wage basis master: which salary parts a PF / ESIC rule is worked on; added with "+" from the rule form. */
class WageBasisTest extends TestCase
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

    public function test_plus_creates_a_wage_basis_and_returns_it_for_the_list(): void
    {
        $this->postJson(route('payroll-rules.wage-bases.store'), [
            'code' => 'basic_da_special', 'name' => 'Basic + DA + Special', 'parts' => ['basic', 'da', 'head_special_allowance'], 'quick' => 1,
        ])->assertOk()->assertJsonPath('option.text', 'Basic + DA + Special');

        $basis = WageBasis::where('code', 'basic_da_special')->firstOrFail();
        $this->assertSame('Basic + DA + Special Allowance', $basis->partsLabel());

        $this->postJson(route('payroll-rules.wage-bases.store'), ['code' => 'empty_one', 'name' => 'Empty', 'parts' => [], 'quick' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('parts');

        $this->get(route('payroll-rules.index'))->assertOk()->assertSee('Basic + DA + Special')->assertSee('data-quick-add="wage_basis"', false);
    }

    public function test_pf_on_a_custom_wage_basis(): void
    {
        $basis = WageBasis::create(['code' => 'bds', 'name' => 'Basic + DA + Special', 'parts' => ['basic', 'da', 'head_special_allowance'], 'status' => 1]);
        $rule = StatutoryPayrollRule::create([
            'rule_type' => 'pf', 'name' => 'PF on Basic + DA + Special', 'effective_from' => '2000-01-01', 'wage_basis_id' => $basis->id,
            'wage_ceiling' => 0, 'employee_rate' => 0.12, 'employer_rate' => 0.12, 'pension_rate' => 0, 'status' => 1,
        ]);
        $this->assertSame('bds', $rule->wage_basis, 'Old code column follows the master');

        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id, 'employee_code' => 'WB1', 'name' => 'Wage Basis',
            'joining_date' => '2026-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'pf_rule_id' => $rule->id, 'esic_applicable' => false,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2026-01-01',
            'basic_monthly' => 15000, 'da_monthly' => 2000, 'other_monthly' => 3000, 'income_tax_applicable' => 0,
            'heads' => [SalaryHead::where('code', 'special_allowance')->value('id') => 10000],
        ]);
        $this->markAttendance('2026-09');
        $this->post(route('payroll.calculate'), ['period_month' => '2026-09'])->assertSessionHasNoErrors();

        $row = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail();
        // 12% of (15,000 + 2,000 + 10,000); "Other" 3,000 is not part of this basis.
        $this->assertSame(3240.0, (float) $row->items->firstWhere('component_name', 'Employee PF')->amount);
    }

    public function test_a_wage_basis_in_use_cannot_be_removed(): void
    {
        $basis = WageBasis::where('code', 'basic_da')->firstOrFail();
        $this->delete(route('payroll-rules.wage-bases.destroy', $basis))->assertSessionHasErrors('wage_basis');
        $this->assertNotNull($basis->fresh());

        $unused = WageBasis::create(['code' => 'unused', 'name' => 'Unused', 'parts' => ['basic'], 'status' => 1]);
        $this->delete(route('payroll-rules.wage-bases.destroy', $unused))->assertSessionHasNoErrors();
        $this->assertNull(WageBasis::find($unused->id));
    }
}
