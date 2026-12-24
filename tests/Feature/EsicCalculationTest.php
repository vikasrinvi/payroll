<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** ESIC as in the old payroll: 0.75% / 3.25% of earned Basic + DA, rounded up to the next rupee. */
class EsicCalculationTest extends TestCase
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

    public function test_esic_on_basic_and_da_rounded_up(): void
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'ESI1', 'name' => 'Esic Person',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'esic_applicable' => true]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 15900,
            'basic_monthly' => 11000, 'da_monthly' => 900, 'other_monthly' => 4000,
            'pf_applicable' => false, 'esic_applicable' => true, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $items = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail()->items->pluck('amount', 'component_name');

        // 0.75% of 11,900 = 89.25 -> 90; 3.25% = 386.75 -> 387. Other allowance (4,000) is not ESIC wage.
        $this->assertEquals(90.0, (float) $items['Employee ESIC']);
        $this->assertEquals(387.0, (float) $items['Employer ESIC']);

        // The ESIC Statement shows the wage it was worked on, not the gross.
        $engine = app(\App\Reports\ReportEngine::class);
        $line = $engine->run($engine->normalize(['dataset' => 'esic_statement', 'month_from' => '2025-07', 'month_to' => '2025-07', 'search' => 'ESI1']), false)['lines']->first();
        $this->assertEquals(11900.0, $line['values']['esic_wages']);
        $this->assertEquals(90.0, $line['values']['employee_share']);
    }

    /** Salary 20,000 till $raisedFrom, then 23,000 (Basic only). */
    private function esicEmployee(string $joining = '2025-01-01', string $raisedFrom = '2025-06-01', bool $esic = true): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'ESP1', 'name' => 'Esic Period',
            'joining_date' => $joining, 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'esic_applicable' => $esic]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => $joining, 'effective_to' => Carbon::parse($raisedFrom)->subDay()->toDateString(),
            'basic_monthly' => 20000, 'pf_applicable' => false, 'esic_applicable' => $esic, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => $raisedFrom,
            'basic_monthly' => 23000, 'pf_applicable' => false, 'esic_applicable' => $esic, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        return $employee;
    }

    private function esicItems(Employee $employee, string $month)
    {
        $this->markAttendance($month);
        $this->post(route('payroll.calculate'), ['period_month' => $month])->assertSessionHasNoErrors();

        return PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail()->items->pluck('amount', 'component_name');
    }

    public function test_esic_stays_until_the_contribution_period_ends_after_a_raise(): void
    {
        // April (first month of the period) was 20,000; July is 23,000, above the 21,000 limit.
        $items = $this->esicItems($this->esicEmployee(), '2025-07');

        // On the actual wage: 0.75% of 23,000 = 172.50 -> 173; 3.25% = 747.50 -> 748.
        $this->assertEquals(173.0, (float) $items['Employee ESIC']);
        $this->assertEquals(748.0, (float) $items['Employer ESIC']);
    }

    public function test_esic_stops_when_the_next_contribution_period_starts_above_the_limit(): void
    {
        Carbon::setTestNow(Carbon::create(2025, 11, 5, 10));

        $this->assertArrayNotHasKey('Employee ESIC', $this->esicItems($this->esicEmployee(), '2025-10')->all());
    }

    public function test_no_esic_when_the_period_began_above_the_limit(): void
    {
        // Raised before April: the period began at 23,000.
        $this->assertArrayNotHasKey('Employee ESIC', $this->esicItems($this->esicEmployee('2025-01-01', '2025-03-01'), '2025-07')->all());
    }

    public function test_esic_period_counts_from_the_joining_month(): void
    {
        // Joined in June at 20,000, 23,000 from July.
        $items = $this->esicItems($this->esicEmployee('2025-06-10', '2025-07-01'), '2025-07');

        $this->assertEquals(173.0, (float) $items['Employee ESIC']);
    }

    public function test_no_esic_on_the_employee_wins_over_the_period(): void
    {
        $this->assertArrayNotHasKey('Employee ESIC', $this->esicItems($this->esicEmployee('2025-01-01', '2025-06-01', false), '2025-07')->all());
    }

    public function test_pf_is_in_whole_rupees(): void
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'PFR1', 'name' => 'Pf Round',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 12021,
            'basic_monthly' => 12021, 'pf_applicable' => true, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $items = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail()->items->pluck('amount', 'component_name');

        // 12% of 12,021 = 1,442.52 -> 1,443 (50 paise and above up).
        $this->assertEquals(1443.0, (float) $items['Employee PF']);
        // Employer side in whole rupees too.
        foreach (['Employer PF', 'Employer Pension'] as $name) {
            if (isset($items[$name])) {
                $this->assertEquals(round((float) $items[$name]), (float) $items[$name], $name);
            }
        }
    }

    public function test_net_pay_is_rounded_to_whole_rupees(): void
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'RND1', 'name' => 'Round Person',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 30000,
            'basic_monthly' => 30000, 'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        \App\Models\AttendanceEntry::create(['employee_id' => $employee->id, 'attendance_date' => '2025-07-02', 'status' => PayrollConstants::ATTENDANCE_ABSENT]);

        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();

        // 30,000 - 1 day of 31 = 29,032.26 -> paid 29,032.00; 26 paise rounded away.
        $this->assertEquals(29032.0, (float) $row->net_pay);
        $this->assertEquals(-0.26, (float) $row->round_off);
    }
}
