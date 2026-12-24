<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\SalaryHead;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Payroll run paysheet: Basic, DA, Other and Less Other by default; a column per head with "Paysheet details". */
class PaysheetDetailsTest extends TestCase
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

    public function test_paysheet_groups_heads_unless_details_are_ticked(): void
    {
        $head = function (string $code) {
            return SalaryHead::where('code', $code)->firstOrFail();
        };
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => '90070', 'name' => 'Sheet Detail',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000, 'other_monthly' => 1000,
            'loan_amount_monthly' => 300, 'heads' => [$head('hra')->id => 4000, $head('cca')->id => 500, $head('colony')->id => 700]]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $run = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail()->run;

        // Default: no HRA column; Other = HRA + CCA + Other; the advance and House Rent inside Less Other.
        $plain = $this->get(route('payroll.runs.show', $run), self::AJAX)->assertOk()->getContent();
        $this->assertStringContainsString('data-paysheet-details', $plain);
        $this->assertDoesNotMatchRegularExpression('/data-paysheet-details\s+checked/', $plain, 'Not ticked by default');
        $this->assertStringNotContainsString('HRA Earn', $plain);
        $data = app(\App\Repositories\PaysheetRepository::class)->forRun($run);
        $line = $data['sheet']->first(function ($line) use ($employee) {
            return $line['employee']->id === $employee->id;
        });
        $this->assertSame(['Basic', 'DA', 'Other'], array_keys($line['rates']));
        $this->assertEqualsWithDelta(5500, $line['rates']['Other'], 0.01, 'Other = HRA 4,000 + CCA 500 + Other 1,000');
        $this->assertEqualsWithDelta(1000, $line['other_deductions'][$head('other_expense')->name], 0.01, 'Less Other = advance 300 + House Rent 700');

        // Ticked: a column for every Add head, each deduction by its own name.
        $detailed = $this->get(route('payroll.runs.show', ['payrollRun' => $run, 'details' => 1]), self::AJAX)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-paysheet-details\s+checked/', $detailed);
        $this->assertStringContainsString('HRA Earn', $detailed);
        $this->assertStringContainsString('details=1', $detailed, 'Download follows the tick');
        $data = app(\App\Repositories\PaysheetRepository::class)->forRun($run, true);
        $line = $data['sheet']->first(function ($line) use ($employee) {
            return $line['employee']->id === $employee->id;
        });
        $this->assertEqualsWithDelta(4000, $line['rates']['HRA'], 0.01);
        $this->assertEqualsWithDelta(500, $line['rates'][$head('cca')->name], 0.01);
        $this->assertEqualsWithDelta(1000, $line['rates'][$head('other')->name], 0.01, 'Other on its own');
        $this->assertEqualsWithDelta(700, $line['other_deductions'][$head('colony')->name], 0.01);
        $this->assertEqualsWithDelta(300, $line['other_deductions'][$head('loan_amount')->name], 0.01);
        // Every Deduct head has its own line (0.00 when not cut); TDS stays in its own column.
        $this->assertSame([$head('loan_amount')->name, $head('colony')->name, $head('electricity_charges')->name, $head('other_expense')->name], array_keys($line['deduct']));
        $this->assertEqualsWithDelta(0, $line['deduct'][$head('electricity_charges')->name], 0.01);
        // Every Add head shows even when it is 0 for everyone on the sheet.
        $own = app(\App\Repositories\PaysheetRepository::class)->forRun($run, true, '90070', '90070')['sheet']->first();
        $this->assertArrayHasKey('Conv.', $own['rates'], 'Conveyance (short label) shows at 0');
        // Long head names are short on the sheet.
        $this->assertArrayHasKey('Phone Allow.', $own['rates']);
        $this->assertArrayHasKey('Perform. Allow.', $own['earn']);
        $this->assertArrayHasKey('Fuel Reimb.', $own['rates']);
        $this->assertArrayNotHasKey('Telephone Allowance', $own['rates']);
        $this->assertMatchesRegularExpression('/<div data-line="\d+">Elec\. Chg\.<\/div>/', $this->get(route('payroll.runs.show', ['payrollRun' => $run, 'details' => 1]), self::AJAX)->getContent());
        $this->assertSame(array_keys($line['deduct']), array_keys($own['deduct']));
        $this->assertStringContainsString(e($head('colony')->name), $detailed);
        // Same total either way.
        $this->assertEqualsWithDelta(array_sum(array_column(
            app(\App\Repositories\PaysheetRepository::class)->forRun($run)['sheet']->all(), 'gross')), $data['totals']['gross'], 0.01);

        $csv = $this->downloaded($this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'csv', 'details' => 1]))->assertOk());
        $this->assertStringContainsString('HRA Earn', $csv);
        $csv = $this->downloaded($this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'csv']))->assertOk());
        $this->assertStringNotContainsString('HRA Earn', $csv);

        // Emp. Code From / To: only that range, with its own totals; codes compare as numbers.
        $all = app(\App\Repositories\PaysheetRepository::class)->forRun($run);
        $only = app(\App\Repositories\PaysheetRepository::class)->forRun($run, false, '9007', '90070');
        $this->assertSame([$employee->id], $only['sheet']->pluck('employee.id')->all(), '90070 is between 9007 and 90070; 900700 would not be');
        $this->assertEqualsWithDelta($line['gross'], $only['totals']['gross'], 0.01);
        $this->assertCount(0, app(\App\Repositories\PaysheetRepository::class)->forRun($run, false, '90071')['sheet']);
        $this->assertCount($all['sheet']->count(), app(\App\Repositories\PaysheetRepository::class)->forRun($run, false, '', '')['sheet']);
        $ranged = $this->get(route('payroll.runs.show', ['payrollRun' => $run, 'from' => '90070', 'to' => '90070']), self::AJAX)->assertOk()->getContent();
        $this->assertStringNotContainsString('Emp. Code 90070 to 90070', $ranged, 'The filter is not printed');
        $this->assertStringContainsString('from=90070', $ranged, 'Download keeps the range');
        $csv = $this->downloaded($this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'csv', 'from' => '90071']))->assertOk());
        $this->assertStringNotContainsString('SHEET DETAIL', $csv);
        $this->assertStringNotContainsString('EMPLOYEE PAYSHEET', $csv, 'CSV: data only');
        // Excel, one value per column: the merged title rows on top with the filter, then the data.
        $this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'xlsx_flat', 'from' => '90071']))->assertOk();
        $zip = new \ZipArchive();
        $zip->open(storage_path('app/' . \App\Models\BackgroundTask::latest('id')->first()->file_path));
        $flat = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('Emp. Code 90071 to last', $flat);
        $this->assertStringContainsString('<mergeCell ref="A2:', $flat);
        $this->assertStringContainsString('>Pres<', $flat);

        // Employee Category filter (this employee has none: "none"), and the Earnings heading over earned + GROSS.
        $none = app(\App\Repositories\PaysheetRepository::class)->forRun($run, false, '90070', '90070', 'none');
        $this->assertCount(1, $none['sheet']);
        $this->assertStringContainsString('Category: No category', $none['scope']);
        $category = \App\Models\EmployeeCategory::first() ?: \App\Models\EmployeeCategory::create(['name' => 'Staff', 'code' => 'STF', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->assertCount(0, app(\App\Repositories\PaysheetRepository::class)->forRun($run, false, '90070', '90070', (string) $category->id)['sheet']);
        $this->assertMatchesRegularExpression('/data-band="earn gross"[^>]*>Earnings</', $plain);
        $this->assertMatchesRegularExpression('/data-band="pf_wage pf statutory other total"[^>]*>Contribution &amp; Deductions</', $plain);
        $csv = $this->downloaded($this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'csv', 'from' => '90070', 'to' => '90070', 'category' => 'none']))->assertOk());
        $this->assertStringContainsString('Earnings', $csv);
        $this->assertStringContainsString('SHEET DETAIL', $csv);

        // Filters panel: PF / ESIC / bank / net pay / joining dates…; the sheet, its Download link and the file follow it.
        $employee->forceFill(['bank_name' => 'HDFC Bank'])->save();
        $repo = app(\App\Repositories\PaysheetRepository::class);
        $one = function (array $filters) use ($repo, $run) {
            return $repo->forRun($run, false, '90070', '90070', '', $filters);
        };
        $this->assertCount(1, $one(['f_bank' => 'HDFC'])['sheet']);
        $this->assertCount(0, $one(['f_bank' => 'ICICI'])['sheet']);
        $hasPf = $line['pf'] > 0 ? 'yes' : 'no';
        $this->assertCount(1, $one(['f_pf' => $hasPf])['sheet']);
        $this->assertCount(0, $one(['f_pf' => $hasPf === 'yes' ? 'no' : 'yes'])['sheet']);
        $this->assertCount(0, $one(['f_net_min' => (string) ($line['net'] + 1)])['sheet']);
        $this->assertCount(0, $one(['f_joined_from' => '2099-01-01'])['sheet']);
        $this->assertCount(1, $one(['f_bank' => 'HDFC', 'f_state' => 'draft', 'f_bogus' => 'x'])['sheet'], 'Unknown filters are ignored');
        $this->assertSame(1, $one(['f_bank' => 'HDFC'])['filtersUsed']);
        // Search: any word of the employee's details or amounts; not counted on the Filters button.
        $searchIn = function (string $words) use ($run) {
            return app(\App\Repositories\PaysheetRepository::class)->forRun($run, false, null, null, '', ['f_search' => $words]);
        };
        $someone = app(\App\Repositories\PaysheetRepository::class)->forRun($run, false, '90070', '90070', '')['sheet']->first();
        $person = \App\Models\Employee::where('employee_code', '90070')->firstOrFail();
        $this->assertCount(1, $searchIn('90070')['sheet']);
        $this->assertSame(0, $searchIn('90070')['filtersUsed']);
        $this->assertTrue($searchIn(mb_strtoupper($person->name))['sheet']->contains(function ($line) {
            return $line['employee']->employee_code === '90070';
        }), 'By name, in any case');
        $this->assertGreaterThan(0, $searchIn(number_format((float) $someone['net'], 2))['sheet']->count(), 'Amounts, with or without commas');
        $this->assertCount(0, $searchIn('90070 no-such-word')['sheet'], 'Every word must be found');
        $this->assertStringContainsString('f_search=90070', $this->get(route('payroll.runs.show', ['payrollRun' => $run, 'category' => '', 'f_search' => '90070']), self::AJAX)->assertOk()->getContent(), 'Download keeps the search');
        $filtered = $this->get(route('payroll.runs.show', ['payrollRun' => $run, 'category' => '', 'f_bank' => 'ICICI']), self::AJAX)->assertOk()->getContent();
        $this->assertStringContainsString('f_bank=ICICI', $filtered, 'Download keeps the filters');
        $this->assertStringContainsString('data-paysheet-reset', $filtered);
        $csv = $this->downloaded($this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'csv', 'category' => '', 'f_bank' => 'ICICI']))->assertOk());
        $this->assertStringNotContainsString('90070', $csv, 'The file has only the filtered employees');

        // Remark is always the last column, after the add-ons.
        $sheetData = $repo->forRun($run);
        $groups = \App\Support\PaysheetColumns::groups($sheetData['sheet'], $sheetData['totals'], $sheetData['leaveCodes']);
        $this->assertSame('sign', array_key_last($groups));
        // One line hidden (DA under Basic / DA / Other Allow.): gone from the headings, rows and totals; all lines hidden: the column goes.
        $rateHeadings = $groups['rates'][0];
        $daLine = array_search('DA', $rateHeadings, true);
        $without = \App\Support\PaysheetColumns::withoutLines($groups, 'rates:' . $daLine . ',gross:0,bogus:1');
        $this->assertNotContains('DA', $without['rates'][0]);
        $this->assertCount(count($rateHeadings) - 1, $without['rates'][3]($sheetData['sheet']->first(), 0));
        $this->assertCount(count($rateHeadings) - 1, $without['rates'][4]);
        $this->assertArrayHasKey('gross', $without, 'A one-line column cannot lose its line');
        $this->assertArrayNotHasKey('bank', \App\Support\PaysheetColumns::withoutLines($groups, 'bank:0,bank:1,bank:2'));
        // Sorted by a heading line: net pay high to low, as the screen sends it.
        $nets = \App\Support\PaysheetColumns::sorted($groups, $sheetData['sheet'], 'net:0:desc')->pluck('net')->all();
        $expected = $nets;
        rsort($expected);
        $this->assertSame($expected, $nets);
        $this->assertSame($sheetData['sheet']->all(), \App\Support\PaysheetColumns::sorted($groups, $sheetData['sheet'], 'nope:0:asc')->all());
        $csv = $this->downloaded($this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'csv', 'category' => '', 'hide' => 'rates:' . $daLine]))->assertOk());
        $this->assertDoesNotMatchRegularExpression('/(^|,)DA(,|$)/m', $csv, 'DA heading not in the file');

        // Excel keeps the sheet's layout: company on top, band headings merged over their columns, stacked cells.
        $this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'xlsx', 'from' => '90070', 'to' => '90070']))->assertOk();
        $task = \App\Models\BackgroundTask::latest('id')->first();
        $this->assertStringEndsWith('.xlsx', $task->file_name);
        $zip = new \ZipArchive();
        $zip->open(storage_path('app/' . $task->file_path));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('EMPLOYEE PAYSHEET FOR THE MONTH', $xml);
        $this->assertStringContainsString('>EARNINGS<', $xml);
        $this->assertStringContainsString('<mergeCell ref="A1:', $xml);
        $this->assertStringContainsString("Basic\nDA\nOther", $xml);
        $this->assertStringNotContainsString('All Departments', $xml);
        $this->assertStringNotContainsString('Run #', $xml);
        $this->assertStringNotContainsString('All Departments', $plain);

        // Page size beside Print: listed, and sent with the download.
        $this->assertStringContainsString('data-print-paper', $plain);
        $this->assertStringContainsString('>Legal (216', $plain);
        $this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'csv', 'paper' => 'legal', 'orientation' => 'portrait']))->assertOk();
        $payload = \App\Models\BackgroundTask::latest('id')->first()->payload;
        $this->assertSame(['legal', 'portrait'], [$payload['paper'], $payload['orientation']]);

        // Excel prints on the page picked, with page numbers.
        $this->get(route('payroll.runs.download', ['payrollRun' => $run, 'format' => 'xlsx', 'paper' => 'legal', 'orientation' => 'portrait']))->assertOk();
        $zip = new \ZipArchive();
        $zip->open(storage_path('app/' . \App\Models\BackgroundTask::latest('id')->first()->file_path));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('orientation="portrait" paperSize="5"', $xml);
        $this->assertStringContainsString('Page &amp;P of &amp;N', $xml);

        // PDF and Print: a place for the page number in the heading, Legal set closer.
        $page = view('payroll.paysheet-pdf', [
            'sheet' => collect(), 'keys' => [], 'groups' => [], 'company' => 'X', 'monthLabel' => 'October 2026',
            'printedOn' => now(), 'pageSize' => 'legal landscape',
        ])->render();
        $this->assertStringContainsString('data-page-number', $page);
        $this->assertStringContainsString('font-size: 9px', $page);
        $this->assertStringContainsString('fitPaysheetToPage', $page);
        $this->assertStringContainsString('data-page-number', $plain);
    }
}
