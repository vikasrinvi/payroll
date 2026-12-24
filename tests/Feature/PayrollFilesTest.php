<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\BankTransferFile;
use App\Support\PayrollConstants;
use App\Support\PfEcrFile;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Monthly upload files of a payroll run: bank transfer (NEFT CSV) and EPFO ECR. */
class PayrollFilesTest extends TestCase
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

    private function employee(string $code, string $name, float $basic, bool $pf, array $attributes = []): Employee
    {
        $employee = Employee::create($attributes + ['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => $name,
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => $basic, 'basic_monthly' => $basic,
            'pf_applicable' => $pf, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        return $employee;
    }

    private function runFor(Employee $employee): \App\Models\PayrollRun
    {
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();

        return PayrollEmployee::where('employee_id', $employee->id)->firstOrFail()->run;
    }

    public function test_bank_file_has_bank_paid_employees_only(): void
    {
        $paid = $this->employee('BNK1', 'Bank Person', 30000, false, ['bank_name' => 'State Bank of India', 'bank_account_number' => '00123456789', 'bank_ifsc' => 'sbin0001234']);
        $this->employee('BNK2', 'Cash Person', 20000, false, ['payment_mode' => PayrollConstants::PAYMENT_CASH, 'bank_account_number' => '111', 'bank_ifsc' => 'SBIN0001234']);
        $this->employee('BNK3', 'No Ifsc', 20000, false, ['bank_account_number' => '222']);
        $run = $this->runFor($paid);

        $file = BankTransferFile::build($run);
        $mine = collect($file['rows'])->firstWhere(1, 'BNK1');
        $this->assertSame(['Bank Person', 'State Bank of India', '00123456789', 'SBIN0001234', 30000.0, 'Salary Jul 2025'], array_slice($mine, 2));
        $this->assertNull(collect($file['rows'])->firstWhere(1, 'BNK2'));
        $this->assertContains('BNK3 - No Ifsc', $file['skipped']);
        $this->assertGreaterThan(0, $file['drafts']);

        // Excel by default: the account number stays text (leading zero kept).
        $response = $this->get(route('payroll.runs.bank-file', $run))->assertOk();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('<t xml:space="preserve">00123456789</t>', $sheet);
        $this->assertStringContainsString('<v>30000</v>', $sheet);

        $csv = $this->get(route('payroll.runs.bank-file', [$run, 'format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Sr. No.","Employee Code","Beneficiary Name"', $csv);
        $this->assertStringContainsString('BNK1,"Bank Person","State Bank of India",00123456789,SBIN0001234,30000.00,"Salary Jul 2025"', $csv);
    }

    public function test_ecr_splits_employer_share_into_eps_and_epf(): void
    {
        $member = $this->employee('ECR1', 'Pf Ecr-One', 12021, true, ['uan_number' => '100000000001', 'date_of_birth' => '1990-01-01']);
        $this->employee('ECR2', 'Senior Member', 12021, true, ['uan_number' => '100000000002', 'date_of_birth' => '1960-01-01']);
        $this->employee('ECR3', 'No Uan', 12021, true);
        $this->employee('ECR4', 'No Pf', 12021, false, ['uan_number' => '100000000004']);
        $this->employee('ECR6', 'No Eps', 12021, true, ['uan_number' => '100000000006', 'eps_applicable' => false]);
        $run = $this->runFor($member);

        $file = PfEcrFile::build($run);
        // 12% of 12,021 = 1,443 each side; EPS 8.33% of 12,021 = 1,001; employer EPF 1,443 - 1,001 = 442.
        $this->assertContains('100000000001#~#PF ECR ONE#~#12021#~#12021#~#12021#~#12021#~#1443#~#1001#~#442#~#0#~#0', $file['lines']);
        // Age 58 and above: no EPS, the whole employer share is EPF.
        $this->assertContains('100000000002#~#SENIOR MEMBER#~#12021#~#12021#~#0#~#12021#~#1443#~#0#~#1443#~#0#~#0', $file['lines']);
        // Not in the pension scheme: no EPS either.
        $this->assertContains('100000000006#~#NO EPS#~#12021#~#12021#~#0#~#12021#~#1443#~#0#~#1443#~#0#~#0', $file['lines']);
        $this->assertContains('ECR3 - No Uan', $file['skipped']);
        $this->assertEmpty(array_filter($file['lines'], function ($line) {
            return strpos($line, '100000000004') === 0;
        }));

        $text = $this->get(route('payroll.runs.ecr', $run))->assertOk()->streamedContent();
        $this->assertStringContainsString('100000000001#~#PF ECR ONE#~#', $text);
    }

    public function test_run_view_offers_both_files(): void
    {
        $member = $this->employee('ECR5', 'View Person', 12021, true, ['uan_number' => '100000000005', 'bank_account_number' => '333', 'bank_ifsc' => 'SBIN0001234']);
        $run = $this->runFor($member);

        $this->get(route('payroll.runs.show', $run))->assertOk()
            ->assertSee('Bank transfer file (Excel)')
            ->assertSee('PF ECR file (EPFO)')
            ->assertSee(route('payroll.runs.ecr', $run));
    }
}
