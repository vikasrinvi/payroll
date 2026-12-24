<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Bonus is not in use yet: while switched off it is neither calculated nor shown anywhere. */
class BonusHiddenTest extends TestCase
{
    use DatabaseTransactions;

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

    /** Low salary, so the bonus provision would apply if bonus were on. */
    private function bonusItem(): ?float
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'BON1', 'name' => 'Bonus Person',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 15000, 'basic_monthly' => 15000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $item = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail()->items->firstWhere('component_name', 'Bonus Provision');

        return $item ? (float) $item->amount : null;
    }

    public function test_bonus_is_hidden_while_switched_off(): void
    {
        config(['payroll.payroll_rules.bonus.enabled' => false]);

        $this->assertNull($this->bonusItem(), 'No bonus provision in salary');
        $this->get(route('payroll-reports.index'))->assertOk()->assertDontSee('Bonus &amp; Provisions', false);
        $this->get(route('payroll-components.index'))->assertOk()->assertDontSee('Bonus Provision');
        $this->get(route('employees.history', Employee::where('employee_code', 'BON1')->firstOrFail()))->assertOk()->assertDontSee('Bonus / Gratuity Bucket');
    }

    public function test_bonus_comes_back_when_switched_on(): void
    {
        config(['payroll.payroll_rules.bonus.enabled' => true]);

        $this->assertGreaterThan(0, $this->bonusItem());
        $this->get(route('payroll-reports.index'))->assertOk()->assertSee('Bonus &amp; Provisions', false);
    }
}
