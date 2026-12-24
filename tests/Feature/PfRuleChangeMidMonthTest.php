<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\StatutoryPayrollRule;
use App\Models\User;
use App\Models\WageBasis;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** PF ceiling changed mid-month in Statutory Rules: the employee's PF is split by days. */
class PfRuleChangeMidMonthTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2031, 10, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_ceiling_15000_till_16th_and_25000_from_17th(): void
    {
        $basicDa = WageBasis::where('code', 'basic_da')->value('id');
        // Only this test's ceiling rules for September 2031.
        StatutoryPayrollRule::where('rule_type', 'pf')->update(['status' => 0]);
        $rule = function ($ceiling, $from, $to) use ($basicDa) {
            return StatutoryPayrollRule::create(['rule_type' => 'pf', 'name' => "Test PF $ceiling", 'effective_from' => $from, 'effective_to' => $to,
                'wage_basis' => 'basic_da', 'wage_basis_id' => $basicDa, 'wage_ceiling' => $ceiling, 'employee_rate' => 0.12, 'employer_rate' => 0.12, 'pension_rate' => 0, 'status' => 1]);
        };
        $rule(15000, '2000-01-01', '2031-09-16');
        $current = $rule(25000, '2031-09-17', null);

        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'PFM1', 'name' => 'Pf Midmonth',
            'joining_date' => '2031-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'pf_rule_id' => $current->id,
            'uan_number' => '100000000091', 'date_of_birth' => '1990-01-01']);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2031-01-01', 'gross_monthly' => 65556,
            'basic_monthly' => 36857, 'da_monthly' => 943, 'other_monthly' => 27756, 'pf_applicable' => true, 'pf_rule_id' => $current->id,
            'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        $this->markAttendance('2031-09');
        $this->post(route('payroll.calculate'), ['period_month' => '2031-09'])->assertSessionHasNoErrors();
        $pf = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail()->items->firstWhere('component_name', 'Employee PF');

        // 15,000 × 16/30 + 25,000 × 14/30 = 19,666.67; 12% = 2,360.
        $this->assertEquals(2360.0, (float) $pf->amount);
        $this->assertCount(2, $pf->meta['segments']);

        // ECR: EPF wages are the days-weighted 19,667 (not the last part's 25,000), so EE 2,360 is 12% of them;
        // EPS / EDLI wages stop at 15,000, EPS 1,250, ER the rest.
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $file = \App\Support\PfEcrFile::build(\App\Models\PayrollRun::findOrFail($row->payroll_run_id));
        $line = collect($file['lines'])->first(function ($line) {
            return strpos($line, '100000000091#~#') === 0;
        });
        $this->assertNotNull($line);
        $this->assertSame(['19667', '15000', '15000', '2360', '1250', '1110'], array_slice(explode('#~#', $line), 3, 6));
    }
}
