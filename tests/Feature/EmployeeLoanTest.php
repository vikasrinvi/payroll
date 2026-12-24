<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Loans & advances: the EMI is cut every salary month until the balance is nil. */
class EmployeeLoanTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 1, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(string $code): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => 'Loan ' . $code,
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 30000, 'basic_monthly' => 30000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        return $employee;
    }

    private function recovery(Employee $employee, string $month, string $name = 'Loan Recovery'): ?float
    {
        $this->markAttendance($month);
        $this->post(route('payroll.calculate'), ['period_month' => $month])->assertSessionHasNoErrors();
        $item = $this->row($employee, $month)->items->firstWhere('component_name', $name);

        return $item ? (float) $item->amount : null;
    }

    private function row(Employee $employee, string $month): PayrollEmployee
    {
        return PayrollEmployee::with('items')->where('employee_id', $employee->id)->whereHas('run.period', function ($query) use ($month) {
            $query->where('period_key', $month);
        })->latest('id')->firstOrFail();
    }

    private function transfer(Employee $employee, string $month): void
    {
        $this->row($employee, $month)->update(['status' => PayrollConstants::PAYROLL_PAID]);
    }

    public function test_emi_until_balance_is_nil(): void
    {
        $employee = $this->employee('LN1');
        $this->postJson(route('loans.store'), ['employee_id' => $employee->id, 'loan_type' => 'loan', 'amount' => 10000, 'emi_amount' => 3000,
            'start_month' => '2025-09', 'status' => EmployeeLoan::STATUS_ACTIVE])->assertOk();
        $loan = EmployeeLoan::where('employee_id', $employee->id)->firstOrFail();

        $this->assertNull($this->recovery($employee, '2025-08'));
        foreach (['2025-09' => 3000.0, '2025-10' => 3000.0, '2025-11' => 3000.0] as $month => $amount) {
            $this->assertSame($amount, $this->recovery($employee, $month), $month);
            $this->transfer($employee, $month);
        }
        // Only 1,000 is left.
        $this->assertSame(1000.0, $this->recovery($employee, '2025-12'));
        $this->assertSame(0.0, $loan->fresh()->balance());
        $this->assertSame(29000.0, (float) $this->row($employee, '2025-12')->net_pay);
    }

    public function test_recalculating_a_draft_does_not_recover_twice(): void
    {
        $employee = $this->employee('LN2');
        EmployeeLoan::create(['employee_id' => $employee->id, 'loan_type' => 'advance', 'amount' => 5000, 'emi_amount' => 5000, 'start_month' => '2025-10', 'status' => EmployeeLoan::STATUS_ACTIVE]);

        $this->assertSame(5000.0, $this->recovery($employee, '2025-10', 'Advance Recovery'));
        $this->assertSame(5000.0, $this->recovery($employee, '2025-10', 'Advance Recovery'));
        $this->assertNull($this->recovery($employee, '2025-11', 'Advance Recovery'));
    }

    public function test_paused_loan_is_not_recovered_and_transferred_month_keeps_its_emi(): void
    {
        $employee = $this->employee('LN3');
        $loan = EmployeeLoan::create(['employee_id' => $employee->id, 'loan_type' => 'loan', 'amount' => 9000, 'emi_amount' => 2000, 'start_month' => '2025-10', 'status' => EmployeeLoan::STATUS_ACTIVE]);
        $this->assertSame(2000.0, $this->recovery($employee, '2025-10'));
        $this->transfer($employee, '2025-10');

        $this->putJson(route('loans.update', $loan), ['employee_id' => $employee->id, 'loan_type' => 'loan', 'amount' => 9000, 'emi_amount' => 4000,
            'start_month' => '2025-10', 'status' => EmployeeLoan::STATUS_PAUSED])->assertOk();
        $this->assertNull($this->recovery($employee, '2025-11'));
        // October was transferred with 2,000; working it out again keeps 2,000.
        $trial = app(\App\Repositories\PayrollRunRepository::class)->trialCalculation($this->row($employee, '2025-10'));
        $this->assertSame((float) $this->row($employee, '2025-10')->net_pay, $trial['net_pay']);
        $this->assertSame(7000.0, $loan->fresh()->balance());
    }

    public function test_page_and_rules(): void
    {
        $employee = $this->employee('LN4');
        $this->get(route('loans.index'))->assertOk()->assertSee('Loans &amp; Advances', false)->assertSee('data-page-help="loans"', false);

        $this->postJson(route('loans.store'), ['employee_id' => $employee->id, 'loan_type' => 'loan', 'amount' => 1000, 'emi_amount' => 2000,
            'start_month' => '2025-10', 'status' => 1])->assertStatus(422)->assertJsonValidationErrors('emi_amount');

        $loan = EmployeeLoan::create(['employee_id' => $employee->id, 'loan_type' => 'loan', 'amount' => 6000, 'emi_amount' => 3000, 'start_month' => '2025-10', 'status' => 1]);
        $this->recovery($employee, '2025-10');
        $this->transfer($employee, '2025-10');

        // Not below what was recovered, and not removed once recovered in a transferred salary.
        $this->putJson(route('loans.update', $loan), ['employee_id' => $employee->id, 'loan_type' => 'loan', 'amount' => 2000, 'emi_amount' => 1000,
            'start_month' => '2025-10', 'status' => 1])->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->deleteJson(route('loans.destroy', $loan))->assertStatus(422);
        $this->get(route('loans.index'))->assertSee('Loan LN4')->assertSee('3,000.00');
    }
}
