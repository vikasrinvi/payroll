<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\FinalSettlement;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Full & Final: leave encashment, gratuity, notice shortfall and loan balance, then locked. */
class FinalSettlementTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 11, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function leaver(string $code, string $joined): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => 'Leaver ' . $code,
            'joining_date' => $joined, 'notice_date' => '2025-09-26', 'separation_date' => '2025-10-15', 'status' => PayrollConstants::EMPLOYEE_SEPARATED]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => $joined, 'gross_monthly' => 30000, 'basic_monthly' => 20000, 'da_monthly' => 6000,
            'other_monthly' => 4000, 'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        return $employee;
    }

    private function inputs(array $changes = []): array
    {
        return $changes + ['leave_days' => 10, 'notice_days_required' => 30, 'notice_days_served' => 20, 'gratuity_mode' => 'auto',
            'other_earnings' => 0, 'other_deductions' => 0];
    }

    public function test_settlement_figures_and_settling(): void
    {
        // 6 yr 7 mo 15 d of service -> gratuity for 7 years.
        $employee = $this->leaver('FF1', '2019-03-01');
        $loan = EmployeeLoan::create(['employee_id' => $employee->id, 'loan_type' => 'loan', 'amount' => 5000, 'emi_amount' => 1000, 'start_month' => '2026-01', 'status' => EmployeeLoan::STATUS_ACTIVE]);

        $this->get(route('settlements.index'))->assertOk()->assertSee('Leaver FF1')->assertSee('Not started');
        // Notice date 26 Sep to last day 15 Oct = 20 days served.
        $this->get(route('settlements.show', $employee))->assertOk()->assertSee('name="notice_days_served" value="20"', false);

        $this->postJson(route('settlements.save', $employee), $this->inputs())->assertOk();
        $settlement = FinalSettlement::where('employee_id', $employee->id)->firstOrFail();
        // Leave 10 x 26,000 / 26 = 10,000; gratuity 26,000 x 15/26 x 7 = 1,05,000;
        // notice 10 short days x 30,000 / 30 = 10,000; loan 5,000.
        $this->assertSame(10000.0, (float) $settlement->leave_encashment);
        $this->assertSame(7, $settlement->gratuity_years);
        $this->assertSame(105000.0, (float) $settlement->gratuity);
        $this->assertSame(10000.0, (float) $settlement->notice_recovery);
        $this->assertSame(5000.0, (float) $settlement->loan_recovery);
        $this->assertSame(100000.0, (float) $settlement->net_payable);

        $this->putJson(route('settlements.settle', $employee))->assertOk();
        $this->assertTrue($settlement->fresh()->isSettled());
        $this->assertSame(EmployeeLoan::STATUS_CLOSED, $loan->fresh()->status);
        $this->assertSame(0.0, $loan->fresh()->balance());
        $this->get(route('loans.index'))->assertSee('Full &amp; Final', false);

        $this->postJson(route('settlements.save', $employee), $this->inputs(['leave_days' => 20]))->assertStatus(422);
        $this->deleteJson(route('settlements.destroy', $employee))->assertStatus(422);
        $this->get(route('settlements.index'))->assertSee('Settled');
    }

    public function test_gratuity_only_after_five_years_unless_chosen(): void
    {
        $employee = $this->leaver('FF2', '2022-01-01');

        $this->postJson(route('settlements.save', $employee), $this->inputs(['notice_days_required' => 0]))->assertOk();
        $settlement = FinalSettlement::where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame(0.0, (float) $settlement->gratuity);
        $this->assertSame(0.0, (float) $settlement->notice_recovery);

        // 3 yr 9 mo 15 d -> 4 years when paid by choice (e.g. death).
        $this->postJson(route('settlements.save', $employee), $this->inputs(['gratuity_mode' => 'yes']))->assertOk();
        $this->assertSame(60000.0, (float) $settlement->fresh()->gratuity);
    }

    public function test_cannot_settle_with_salary_pending(): void
    {
        // Last salary generated while on notice, not transferred yet.
        $employee = $this->leaver('FF3', '2024-01-01');
        $employee->update(['status' => PayrollConstants::EMPLOYEE_ON_NOTICE]);
        $this->markAttendance('2025-10');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-10'])->assertSessionHasNoErrors();
        $this->assertTrue(\App\Models\PayrollEmployee::where('employee_id', $employee->id)->exists());
        $employee->update(['status' => PayrollConstants::EMPLOYEE_SEPARATED]);
        $this->postJson(route('settlements.save', $employee), $this->inputs())->assertOk();

        $this->putJson(route('settlements.settle', $employee))->assertStatus(422);
        $this->get(route('settlements.show', $employee))->assertSee('is not transferred yet');
    }
}
