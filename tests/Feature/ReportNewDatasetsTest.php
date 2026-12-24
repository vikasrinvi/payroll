<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\PayrollEmployee;
use App\Models\StatutoryPayrollRule;
use App\Models\User;
use App\Models\WageBasis;
use App\Reports\Datasets\PfChangeDataset;
use App\Reports\ReportEngine;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** PF stopped / started, arrears, bank and category in reports, and the ready reports built on them. */
class ReportNewDatasetsTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function report(array $params): array
    {
        $engine = app(ReportEngine::class);

        return $engine->run($engine->normalize($params + ['per_page' => 500]));
    }

    private function codes(array $result): array
    {
        return collect($result['lines'])->where('kind', 'row')->pluck('values.employee_code')->filter(function ($code) {
            return strpos((string) $code, 'RND') === 0;
        })->values()->all();
    }

    public function test_pf_change_arrears_bank_and_category(): void
    {
        $basicDa = WageBasis::where('code', 'basic_da')->value('id');
        StatutoryPayrollRule::where('rule_type', 'pf')->update(['status' => 0]);
        $rule = StatutoryPayrollRule::create(['rule_type' => 'pf', 'name' => 'Test PF', 'effective_from' => '2000-01-01', 'wage_basis' => 'basic_da',
            'wage_basis_id' => $basicDa, 'wage_ceiling' => 15000, 'employee_rate' => 0.12, 'employer_rate' => 0.12, 'pension_rate' => 0, 'status' => 1]);
        $field = EmployeeCategory::firstOrCreate(['name' => 'Field Staff'], ['status' => PayrollConstants::STATUS_ACTIVE]);
        $make = function (string $code, array $extra) use ($rule) {
            $employee = Employee::create($extra + ['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => "Report $code",
                'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'pf_rule_id' => $rule->id]);
            $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 8000, 'da_monthly' => 2000,
                'pf_applicable' => true, 'pf_rule_id' => $rule->id, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

            return $employee;
        };
        $stops = $make('RND1', ['bank_name' => 'hdfc bank ltd', 'payment_mode' => PayrollConstants::PAYMENT_BANK, 'employee_category_id' => $field->id]);
        $keeps = $make('RND2', ['bank_name' => 'Other Name', 'bank_ifsc' => 'ICIC0001234', 'payment_mode' => PayrollConstants::PAYMENT_BANK]);
        $cash = $make('RND3', ['payment_mode' => PayrollConstants::PAYMENT_CASH]);

        foreach ([$stops, $keeps, $cash] as $employee) {
            $this->markAttendance('2025-07', $employee);
            $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        }
        // July is transferred (a draft would follow the change below); in August RND1 no longer has PF.
        PayrollEmployee::whereIn('employee_id', [$stops->id, $keeps->id, $cash->id])->get()->each(function (PayrollEmployee $row) {
            $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();
        });
        $stops->forceFill(['pf_rule_id' => null])->save();
        foreach ([$stops, $keeps] as $employee) {
            $this->markAttendance('2025-08', $employee);
            $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-08'], self::AJAX)->assertOk();
        }
        $august = PayrollEmployee::where('employee_id', $keeps->id)->whereHas('run.period', function ($query) {
            $query->where('period_key', '2025-08');
        })->firstOrFail();
        $this->postJson(route('payroll.quick-adjust.save'), ['month' => '2025-08', 'rows_json' => json_encode([$august->id => ['extra_earning' => '500', 'extra_earning_note' => 'Arrears']])], self::AJAX)->assertOk();

        // PF Stopped (July → August): only RND1; RND3 has no August salary.
        $stopped = $this->report(config('payroll_reports.quick_reports.pf_stopped.params'));
        $this->assertSame(['RND1'], $this->codes($stopped));
        $change = collect($this->report(['dataset' => 'pf_change', 'month_from' => '2025-07', 'month_to' => '2025-08'])['lines'])->where('kind', 'row')->keyBy('values.employee_code');
        $this->assertSame(PfChangeDataset::CONTINUES, $change['RND2']['values']['pf_change']);
        $this->assertSame(PfChangeDataset::NO_SALARY, $change['RND3']['values']['pf_change']);

        // Last month (August): PF deducted / not, arrears given.
        $this->assertSame(['RND2'], $this->codes($this->report(config('payroll_reports.quick_reports.pf_deducted.params'))));
        $this->assertSame(['RND1'], $this->codes($this->report(config('payroll_reports.quick_reports.pf_not_deducted.params'))));
        $arrears = $this->report(config('payroll_reports.quick_reports.arrears_given.params'));
        $this->assertSame(['RND2'], $this->codes($arrears));
        $this->assertEquals(500.0, collect($arrears['lines'])->firstWhere('values.employee_code', 'RND2')['values']['arrears']);

        // Bank-wise: HDFC from the name, ICICI from the IFSC, cash left out (July has all three).
        $bank = $this->report(['month_from' => '2025-07', 'month_to' => '2025-07'] + config('payroll_reports.quick_reports.bank_wise.params'));
        $rows = collect($bank['lines'])->where('kind', 'row')->keyBy('values.employee_code');
        $this->assertSame('HDFC', $rows['RND1']['values']['bank_group']);
        $this->assertSame('ICICI', $rows['RND2']['values']['bank_group']);
        $this->assertArrayNotHasKey('RND3', $rows->all());

        // Employee Category filter and column.
        $byCategory = $this->report(['dataset' => 'salary_register', 'month_from' => '2025-07', 'month_to' => '2025-07', 'categories' => [(string) $field->id]]);
        $this->assertSame(['RND1'], $this->codes($byCategory));
        $this->assertContains('category', app(ReportEngine::class)->dataset('salary_register')->meta()['filters']);
    }

    public function test_salary_corrections_and_salary_status_reports_run(): void
    {
        foreach (['salary_status_month', 'salary_not_generated', 'category_wise', 'overpaid_recovery'] as $key) {
            $result = $this->report(config("payroll_reports.quick_reports.$key.params"));
            $this->assertArrayHasKey('lines', $result, $key);
        }
        $this->assertSame(\App\Reports\Datasets\SalaryCorrectionsDataset::RECOVERY,
            app(ReportEngine::class)->normalize(config('payroll_reports.quick_reports.overpaid_recovery.params'))['conditions'][0]['value']);
    }
}
