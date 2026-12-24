<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Support\SalaryStructure;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Old payroll export (EMP_MAST / DESIGNATION / EMPRATE_MAST) -> employees, masters and salary. */
class LegacyImportTest extends TestCase
{
    use DatabaseTransactions;

    private function import(bool $commit = true)
    {
        return $this->artisan('payroll:import-legacy', array_filter([
            'folder' => base_path('tests/Fixtures/legacy'),
            '--commit' => $commit,
        ]));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 12, 10));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_trial_run_saves_nothing(): void
    {
        $this->import(false)->assertExitCode(0);
        $this->assertNull(Employee::where('employee_code', 'T9001')->first());
    }

    public function test_employees_masters_and_salary_are_imported_with_ids_and_constants(): void
    {
        $this->import()->assertExitCode(0);

        $ram = Employee::with(['grade', 'category', 'reportingTo'])->where('employee_code', 'T9001')->firstOrFail();
        $this->assertSame('Ram Kumar', $ram->name);
        $this->assertSame('Shyam Lal', $ram->father_name);
        $this->assertSame('2020-04-01', $ram->joining_date->toDateString());
        $this->assertSame(PayrollConstants::GENDER_MALE, $ram->gender);
        $this->assertSame(PayrollConstants::PAYMENT_BANK, $ram->payment_mode);
        $this->assertSame('TSK', $ram->grade->code);
        $this->assertSame('TOP', $ram->category->code);
        $this->assertSame('TOFF', Department::find($ram->department_id)->code);
        $this->assertSame('TEST SALES REPRESENTATIVE', $ram->designation);
        $this->assertSame('HDFC Bank', $ram->bank_name);
        $this->assertSame('9876543210', $ram->mobile, 'Leading 0 removed');
        $this->assertSame('1234', $ram->esic_ip_number, 'Kept as in the file even though it is not 10 digits');
        $this->assertSame('Village Road, Jhansi, Uttar Pradesh - 284001', ucwords(strtolower($ram->permanent_address)));
        $this->assertStringContainsString('SIPRI BAZAR', $ram->address);
        $this->assertSame('T9002', $ram->reportingTo->employee_code);
        $this->assertSame(PayrollConstants::EMPLOYEE_ACTIVE, $ram->status);
        $this->assertSame('2020-09-30', $ram->probation_end_date->toDateString(), 'Confirmed 1 Oct 2020 -> probation ended the day before');
        $this->assertSame('TEST MANAGER', Designation::where('code', 'TMGR')->value('title'), 'Extra spaces removed');

        $sita = Employee::where('employee_code', 'T9002')->firstOrFail();
        $this->assertTrue($sita->is_dealer_employee);
        $this->assertSame(PayrollConstants::PAYMENT_CASH, $sita->payment_mode);
        $this->assertSame(PayrollConstants::EMPLOYEE_PROBATION, $sita->status, 'Confirmation date still ahead');
        $this->assertSame('2020-01-01', optional($sita->date_of_birth)->toDateString(), 'Kept as in the file (listed to check)');

        $salary = SalaryStructure::latest($ram->fresh());
        $this->assertSame('2026-08-01', $salary->effective_from->toDateString());
        $this->assertEquals(20000, $salary->basic_monthly);
        $this->assertEquals(943, $salary->da_monthly);
        $this->assertEquals(25943, $salary->gross_monthly, 'Basic + DA + Special Allowance');
        $this->assertEquals(1000, $salary->tds_monthly);
        $this->assertTrue((bool) $salary->pf_applicable);
        $this->assertFalse((bool) $salary->esic_applicable, 'ESIC flag I -> No');
        $this->assertTrue((bool) $ram->fresh()->income_tax_applicable, 'Fixed TDS in the file');
        $this->assertEquals(5000, $salary->amount('special_allowance'));
        $this->assertEquals(50, $salary->amount('colony'));
    }

    public function test_running_again_updates_instead_of_duplicating(): void
    {
        $rates = function () {
            return EmployeeSalaryRate::whereHas('employee', function ($query) {
                $query->where('employee_code', 'T9001');
            })->count();
        };
        $this->import()->assertExitCode(0);
        $first = $rates();
        $this->import()->assertExitCode(0);

        $this->assertSame(1, Employee::where('employee_code', 'T9001')->count());
        $this->assertGreaterThan(0, $first);
        $this->assertSame($first, $rates(), 'Same salary again: no new rate rows');
    }
}
