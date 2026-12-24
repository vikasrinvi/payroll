<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\ReportTemplate;
use App\Models\User;
use App\Reports\ReportEngine;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ReportBuilderTest extends TestCase
{
    use DatabaseTransactions;

    private const MONTH = '2025-06';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 7, 10, 10));
        $this->actingAs($this->admin());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    private function ajax(): array
    {
        return ['X-Requested-With' => 'XMLHttpRequest'];
    }

    /** Two departments, three employees with June 2025 salary generated. */
    private function payrollData(): array
    {
        $companyId = optional(Employee::first())->company_id;
        $alpha = Department::create(['company_id' => $companyId, 'code' => 'RPTA', 'name' => 'Report Alpha', 'status' => 1]);
        $beta = Department::create(['company_id' => $companyId, 'code' => 'RPTB', 'name' => 'Report Beta', 'status' => 1]);
        $people = [];
        foreach ([['RPT01', $alpha, 30000], ['RPT02', $alpha, 50000], ['RPT03', $beta, 80000]] as [$code, $department, $gross]) {
            $employee = Employee::create([
                'company_id' => $companyId, 'department_id' => $department->id, 'employee_code' => $code,
                'name' => 'Report ' . $code, 'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE,
                'uan_number' => '1000000000' . substr($code, -2),
            ]);
            $this->addSalary([
                'employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => $gross,
                'basic_monthly' => $gross / 2, 'other_monthly' => $gross / 2, 'pf_applicable' => true,
                'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE,
            ]);
            $people[$code] = $employee;
        }
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertRedirect()->assertSessionHasNoErrors();

        return [$people, $alpha, $beta];
    }

    private function preview(array $params): string
    {
        return $this->getJson(route('payroll-reports.preview', $params), $this->ajax())->assertOk()->json('html');
    }

    public function test_page_and_every_report_type_and_ready_report_open(): void
    {
        $this->payrollData();
        $this->get(route('payroll-reports.index'))->assertOk()->assertSee('Ready reports')->assertSee('Build a report');

        foreach (array_keys(app(ReportEngine::class)->datasets()) as $dataset) {
            $this->getJson(route('payroll-reports.preview', [
                'dataset' => $dataset, 'month_from' => self::MONTH, 'month_to' => self::MONTH,
                'date_from' => '2025-01-01', 'date_to' => '2025-07-10', 'year' => 2025,
            ]), $this->ajax())->assertOk()->assertJsonStructure(['html', 'rows']);
        }

        foreach (array_keys(config('payroll_reports.quick_reports')) as $quick) {
            $this->get(route('payroll-reports.index', ['quick' => $quick]))->assertOk();
        }
    }

    public function test_filters_conditions_grouping_and_totals(): void
    {
        [$people, $alpha] = $this->payrollData();
        $base = ['dataset' => 'salary_register', 'month_from' => self::MONTH, 'month_to' => self::MONTH, 'search' => 'Report RPT'];

        $all = $this->preview($base + ['columns' => ['employee_code', 'gross_monthly', 'net_pay']]);
        $this->assertStringContainsString('RPT01', $all);
        $this->assertStringContainsString('RPT03', $all);
        $this->assertStringContainsString('1,60,000.00', $all, 'Grand total of fixed gross in Indian format');

        $department = $this->preview($base + ['departments' => [$alpha->id], 'columns' => ['employee_code', 'gross_monthly']]);
        $this->assertStringNotContainsString('RPT03', $department);
        $this->assertStringContainsString('80,000.00', $department);

        $condition = $this->preview($base + [
            'columns' => ['employee_code', 'gross_monthly'],
            'conditions' => [['column' => 'gross_monthly', 'op' => 'gte', 'value' => '50000']],
        ]);
        $this->assertStringNotContainsString('RPT01', $condition);
        $this->assertStringContainsString('RPT02', $condition);

        $summary = $this->preview($base + ['columns' => ['department', 'gross_monthly'], 'group_by' => 'department', 'mode' => 'summary']);
        $this->assertStringContainsString('Report Alpha', $summary);
        $this->assertStringContainsString('80,000.00', $summary, 'Alpha department = 30,000 + 50,000');

        $detail = $this->preview($base + ['columns' => ['employee_code', 'gross_monthly'], 'group_by' => 'department']);
        $this->assertStringContainsString('Total for Report Alpha', $detail);

        // Unknown columns / operators are ignored instead of breaking the report.
        $this->preview($base + ['columns' => ['password', 'net_pay'], 'conditions' => [['column' => 'id; drop', 'op' => 'eq', 'value' => '1']], 'group_by' => 'evil']);
    }

    public function test_excel_has_the_heading_numbers_and_the_page_picked(): void
    {
        $this->payrollData();
        $this->get(route('payroll-reports.export', [
            'format' => 'xlsx', 'dataset' => 'salary_register', 'month_from' => self::MONTH, 'month_to' => self::MONTH,
            'search' => 'Report RPT', 'group_by' => 'department', 'paper' => 'legal', 'orientation' => 'portrait', 'title' => 'Pay:May/June',
        ]))->assertOk();

        $task = \App\Models\BackgroundTask::latest('id')->first();
        $this->assertStringEndsWith('.xlsx', $task->file_name);
        $zip = new \ZipArchive();
        $zip->open(storage_path('app/' . $task->file_path));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $workbook = $zip->getFromName('xl/workbook.xml');
        $zip->close();
        $this->assertNotFalse(simplexml_load_string($sheet), 'Well-formed');
        $this->assertStringContainsString('PAY:MAY/JUNE', $sheet);
        $this->assertStringContainsString('Grand Total (', $sheet);
        $this->assertStringContainsString('orientation="portrait" paperSize="5"', $sheet);
        $this->assertStringContainsString('Page &amp;P of &amp;N', $sheet);
        $this->assertStringContainsString('name="Pay May June"', $workbook, 'No characters Excel refuses in a sheet name');
        $this->assertMatchesRegularExpression('/<c r="[A-Z]+\d+" s="10"><v>/', $sheet, 'Amounts are numbers');
        $this->assertDoesNotMatchRegularExpression('/<mergeCell ref="([A-Z]+\d+):\1"/', $sheet);
    }

    public function test_pdf_heading_is_as_on_the_paysheet_on_the_page_picked(): void
    {
        $this->payrollData();
        $engine = app(\App\Reports\ReportEngine::class);
        $result = $engine->run($engine->normalize(['dataset' => 'salary_register', 'month_from' => self::MONTH, 'month_to' => self::MONTH, 'title' => 'My Report']), false);
        $html = view('payroll.reports-pdf', [
            'result' => $result, 'engine' => $engine, 'company' => 'Baidyanath', 'printedOn' => now(),
            'pageSize' => 'legal portrait', 'pageWidthMm' => 200, 'generatedBy' => null,
        ])->render();
        $this->assertStringContainsString('size: legal portrait', $html);
        $this->assertStringContainsString('BAIDYANATH', $html);
        $this->assertStringContainsString('MY REPORT', $html);
        $this->assertStringContainsString('Printed On:', $html);

        $page = $this->get(route('payroll-reports.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-report-export="xlsx"', $page);
        $this->assertStringContainsString('data-report-print', $page);
        $this->assertStringContainsString('data-report-paper', $page);
    }

    public function test_pf_statement_and_csv_export(): void
    {
        $this->payrollData();

        $pf = $this->preview(['dataset' => 'pf_statement', 'month_from' => self::MONTH, 'month_to' => self::MONTH, 'search' => 'Report RPT']);
        $this->assertStringContainsString('100000000001', $pf, 'UAN is listed');

        $response = $this->get(route('payroll-reports.export', [
            'format' => 'csv', 'dataset' => 'salary_register', 'month_from' => self::MONTH, 'month_to' => self::MONTH,
            'search' => 'Report RPT', 'columns' => ['employee_code', 'gross_monthly'],
        ]));
        $response->assertOk();
        $csv = $this->downloaded($response);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        // Sr. No. (1, 2, 3…) first, as on screen.
        $this->assertStringContainsString('"Sr. No.","Emp. Code","Monthly Salary"', $csv);
        $this->assertStringContainsString('RPT02,50000.00', $csv);
        $this->assertStringContainsString('"Grand Total (3 records)",,160000.00', $csv);
    }

    public function test_employee_360_summary_answers_management_questions(): void
    {
        [$people, $alpha] = $this->payrollData();
        $employee = $people['RPT02']; // Alpha, gross 50,000 (basic 25,000), PF yes

        // Transfer June salary, take an increment from June, one absent day and one CL in June.
        // Attendance first: once June salary is transferred, June attendance is locked.
        \App\Models\AttendanceEntry::updateOrCreate(['employee_id' => $employee->id, 'attendance_date' => '2025-06-03'], ['status' => PayrollConstants::ATTENDANCE_ABSENT]);
        \App\Models\AttendanceEntry::updateOrCreate(['employee_id' => $employee->id, 'attendance_date' => '2025-06-04'], [
            'status' => PayrollConstants::ATTENDANCE_LEAVE,
            'leave_type_id' => \App\Models\LeaveType::where('code', 'CL')->value('id'), 'leave_day_part' => 'full',
        ]);
        $row = \App\Models\PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2025-06-01', 'gross_monthly' => 55000,
            'basic_monthly' => 27500, 'other_monthly' => 27500, 'pf_applicable' => true,
            'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE,
        ]);
        $this->app->terminate();

        $engine = app(ReportEngine::class);
        $result = $engine->run($engine->normalize([
            'dataset' => 'employee_overview', 'month_to' => self::MONTH, 'departments' => [$alpha->id],
            'columns' => array_keys($engine->dataset('employee_overview')->columns()),
        ]), false);

        $line = $result['lines']->first(function ($line) {
            return $line['values']['employee_code'] === 'RPT02';
        })['values'];

        $this->assertSame(2, $result['row_count'], 'Only the chosen department');
        $this->assertEquals(55000, $line['gross_monthly'], 'Salary as on the month (after increment)');
        $this->assertSame('Transferred', $line['month_status']);
        $this->assertEquals((float) $row->fresh()->net_pay, $line['credited_total']);
        $this->assertEquals(1, $line['months_paid']);
        $this->assertEquals(1, $line['month_absent']);
        $this->assertEquals(1, $line['month_leave']);
        $this->assertEquals(1, $line['leave_taken_year']);
        $this->assertEquals(5000, $line['last_increment']);
        $this->assertEquals('2025-06-01', $line['last_increment_on']);
        $this->assertGreaterThan(0, $line['pf_due_employee'], 'PF due on Basic + DA');
        $this->assertNotNull($line['pf_deducted_month']);

        $this->get(route('payroll-reports.index', ['quick' => 'department_people']))->assertOk()->assertSee('Department Team Summary');
    }

    public function test_dashboard_shows_real_numbers_and_charts(): void
    {
        $this->payrollData();
        $this->app->terminate();

        $response = $this->get(route('dashboard', ['month' => self::MONTH]))->assertOk();
        foreach (['trend', 'status', 'departments', 'attendance'] as $chart) {
            $response->assertSee('data-chart="' . $chart . '"', false);
        }

        $analytics = $response->viewData('analytics');
        $register = app(ReportEngine::class)->run(app(ReportEngine::class)->normalize([
            'dataset' => 'salary_register', 'month_from' => self::MONTH, 'month_to' => self::MONTH, 'columns' => ['net_pay'],
        ]), false);

        // Dashboard and Reports use the same engine, so the numbers agree.
        $this->assertEqualsWithDelta($register['totals']['net_pay'], $analytics['kpis']['net_pay'], 0.01);
        $this->assertSame('June 2025', $analytics['month_label']);
        $this->assertCount(12, $analytics['trend']);
        $this->assertArrayHasKey('Report Alpha', $analytics['headcount']);
        $this->assertNotEmpty($analytics['departments']);
    }

    public function test_pdf_export_renders(): void
    {
        $this->payrollData();
        $response = $this->get(route('payroll-reports.export', [
            'format' => 'pdf', 'dataset' => 'salary_register', 'month_from' => self::MONTH, 'month_to' => self::MONTH,
            'search' => 'Report RPT', 'group_by' => 'department',
        ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('%PDF-', substr(file_get_contents($response->getFile()->getPathname()), 0, 5));
    }

    public function test_reports_can_be_saved_run_and_deleted_by_owner_only(): void
    {
        $this->postJson(route('payroll-reports.templates.store'), [
            'template_name' => 'My PF report', 'dataset' => 'pf_statement', 'month_from' => self::MONTH, 'month_to' => self::MONTH, 'shared' => 1,
        ], $this->ajax())->assertOk()->assertJsonFragment(['message' => 'Report "My PF report" saved. Find it under "Saved reports".']);

        $template = ReportTemplate::where('name', 'My PF report')->firstOrFail();
        $this->assertSame('pf_statement', $template->params['dataset']);
        $this->get(route('payroll-reports.index', ['template' => $template->id]))->assertOk()->assertSee('My PF report');
        // The saved name is the title of the report and of its downloads.
        $engine = app(\App\Reports\ReportEngine::class);
        $this->assertSame('My PF report', $engine->run($engine->normalize($template->params), false)['title']);

        $other = User::where('id', '!=', $this->admin()->id)->first();
        if ($other && ! $other->canAccess('rbac.manage') && $other->canAccess('payroll_reports.view')) {
            $this->actingAs($other)->deleteJson(route('payroll-reports.templates.destroy', $template))->assertForbidden();
            $this->actingAs($this->admin());
        }

        $this->deleteJson(route('payroll-reports.templates.destroy', $template), [], $this->ajax())->assertOk();
        $this->assertNull(ReportTemplate::find($template->id));
    }

    public function test_admin_can_delete_a_report_saved_by_someone_else(): void
    {
        $someone = User::where('id', '!=', $this->admin()->id)->firstOrFail();
        $template = ReportTemplate::create(['name' => 'Saved by someone', 'dataset' => 'pf_statement', 'params' => ['dataset' => 'pf_statement'], 'shared' => true]);
        $template->forceFill(['created_by' => $someone->id])->save();

        $this->get(route('payroll-reports.index'))->assertOk()->assertSee(route('payroll-reports.templates.destroy', $template));
        $this->deleteJson(route('payroll-reports.templates.destroy', $template), [], $this->ajax())->assertOk();
        $this->assertNull(ReportTemplate::find($template->id));
    }

    public function test_employee_with_several_months_is_shown_once(): void
    {
        [$people] = $this->payrollData();
        $this->markAttendance('2025-05');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-05'])->assertSessionHasNoErrors();
        $engine = app(ReportEngine::class);
        $params = [
            'dataset' => 'salary_register', 'month_from' => '2025-05', 'month_to' => self::MONTH,
            'employees' => [$people['RPT01']->id, $people['RPT02']->id],
            'columns' => ['month', 'employee_code', 'employee_name', 'department', 'net_pay'],
            'sort_by' => 'month', 'sort_dir' => 'asc',
        ];

        $lines = $engine->run($engine->normalize($params))['lines']->values();
        $codes = $lines->pluck('values.employee_code')->all();
        $this->assertSame(['RPT01', 'RPT01', 'RPT02', 'RPT02'], $codes, 'Rows of one employee stay together');
        $this->assertSame(2, $lines[0]['span']);
        $this->assertSame(0, $lines[1]['span']);
        $this->assertSame(['employee_code', 'employee_name', 'department'], $lines[0]['merged']);
        $this->assertSame([1, 1, 2, 2], $lines->pluck('serial')->all(), 'Sr. No. counts employees');
        $result = $engine->run($engine->normalize(array_merge($params, ['columns' => ['employee_code', 'employee_name', 'net_pay']])));
        $this->assertSame(['employee_code', 'employee_name', 'month', 'net_pay'], array_keys($result['columns']), 'Employee columns first, month added');

        $html = $this->preview($params);
        $this->assertSame(1, substr_count($html, '>Report RPT01<') + substr_count($html, "Report RPT01\n"), 'Name printed once');
        $this->assertStringContainsString('rowspan="2"', $html);

        // Turned off: plain rows in month order, nothing merged.
        $plain = $engine->run($engine->normalize($params + ['merge_employee' => '0']))['lines']->values();
        $this->assertSame(['RPT01', 'RPT02', 'RPT01', 'RPT02'], $plain->pluck('values.employee_code')->all());
        $this->assertArrayNotHasKey('span', $plain[0]);
    }

    public function test_formula_reads_like_excel_and_explains_mistakes(): void
    {
        $names = ['Monthly Salary' => 'gross', 'PF' => 'pf'];
        $value = function (string $formula, array $row = ['gross' => 30000, 'pf' => 1800]) use ($names) {
            return \App\Reports\ReportFormula::evaluate(\App\Reports\ReportFormula::parse($formula, $names), $row);
        };

        $this->assertSame(14.0, $value('2 + 3 * 4'), '* before +');
        $this->assertSame(20.0, $value('(2 + 3) * 4'));
        $this->assertSame(28200.0, $value('[Monthly Salary] - [pf]'), 'Names in any letter case');
        $this->assertSame(3600.0, $value('[monthly  salary] * 12%'), '12% = 0.12');
        $this->assertSame(6.0, $value('[PF] / [Monthly Salary] × 100'));
        $this->assertSame(-1800.0, $value('-[PF]'));
        $this->assertSame(0.0, $value('[PF]', ['pf' => null]), 'A blank cell counts as 0');
        $this->assertNull($value('[PF] / ([Monthly Salary] - 30000)'), 'Dividing by zero gives a blank');

        foreach (['[Bonus] + 1' => 'no column [Bonus]', '[PF] +' => 'ends too early', '([PF] + 1' => 'no closing ")"', '[PF' => 'no closing "]"', 'system(1)' => 'cannot be read'] as $formula => $message) {
            try {
                \App\Reports\ReportFormula::parse($formula, $names);
                $this->fail("$formula should not be read");
            } catch (\InvalidArgumentException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage(), $formula);
            }
        }
    }

    public function test_columns_in_the_order_arranged_and_formula_columns(): void
    {
        [, $alpha] = $this->payrollData();
        $engine = app(ReportEngine::class);
        $base = ['dataset' => 'salary_register', 'month_from' => self::MONTH, 'month_to' => self::MONTH, 'search' => 'Report RPT', 'sort_by' => 'employee_code'];
        $formulas = [
            ['key' => 'f1', 'label' => 'Double', 'expr' => '[Monthly Salary] * 2', 'type' => 'money'],
            ['key' => 'f2', 'label' => 'Share', 'expr' => '[Double] / [Monthly Salary] * 100', 'type' => 'percent'],
            ['key' => 'f3', 'label' => 'Broken', 'expr' => '[Monthly Salary] / 0', 'type' => 'number'],
            ['key' => 'f4', 'label' => 'Wrong', 'expr' => '[Bonus] + 1'],
            ['key' => 'f5', 'label' => 'monthly salary', 'expr' => '1'],
            ['key' => 'f6', 'label' => 'Not typed yet', 'expr' => '  '],
        ];

        // Usual order: employee columns first, whatever order they were ticked in; formulas at the end.
        $usual = $engine->run($engine->normalize($base + ['columns' => ['gross_monthly', 'employee_code'], 'formulas' => $formulas]));
        $this->assertSame(['employee_code', 'gross_monthly', 'f1', 'f2', 'f3'], array_keys($usual['columns']));

        // Arranged by hand: exactly that order, a formula column placed in the middle.
        $params = $engine->normalize($base + ['columns' => ['f1', 'gross_monthly', 'employee_code'], 'column_order' => '1', 'formulas' => $formulas]);
        $result = $engine->run($params);
        $this->assertSame(['f1', 'gross_monthly', 'employee_code', 'f2', 'f3'], array_keys($result['columns']));
        $this->assertSame(['Double', 'Monthly Salary', 'Emp. Code', 'Share', 'Broken'], array_column($result['columns'], 'label'));

        $first = $result['lines']->first()['values'];
        $this->assertSame('RPT01', $first['employee_code']);
        $this->assertSame(60000.0, $first['f1']);
        $this->assertSame(200.0, $first['f2'], 'A formula can use the formula column before it');
        $this->assertNull($first['f3'], 'Divided by zero: blank');
        $this->assertSame(320000.0, $result['totals']['f1'], 'Amount columns are added up');
        $this->assertSame(200.0, $result['totals']['f2'], 'A percent column is worked out on the totals, not added up');
        $this->assertCount(2, $result['formula_errors']);
        $this->assertStringContainsString('"Wrong" is not shown: there is no column [Bonus]', $result['formula_errors'][0]);
        $this->assertStringContainsString('already has a column with this name', $result['formula_errors'][1]);
        $this->assertContains('Double = [Monthly Salary] * 2', $result['summary'], 'The formula is printed with the filters');

        // Excel / CSV / PDF use the same order.
        $csv = iterator_to_array($engine->csvRows($engine->run($params, false)), false);
        $this->assertSame(['Sr. No.', 'Double', 'Monthly Salary', 'Emp. Code', 'Share', 'Broken'], $csv[0]);
        $this->assertSame(['1', '60000.00', '30000.00', 'RPT01', '200', ''], $csv[1]);
        $html = $this->preview($base + ['columns' => ['f1', 'gross_monthly', 'employee_code'], 'column_order' => '1', 'formulas' => $formulas]);
        $this->assertStringContainsString('3,20,000.00', $html);
        $this->assertStringContainsString('200%', $html);
        $this->assertStringContainsString('data-report-formula-error', $html);
        $head = substr($html, strpos($html, '<thead'));
        $this->assertLessThan(strpos($head, 'Monthly Salary'), strpos($head, 'Double'), 'Double comes before Monthly Salary');

        // Group totals: amounts added up, the percent from the group's totals.
        $summary = $engine->run($engine->normalize($base + ['columns' => ['department', 'gross_monthly'], 'group_by' => 'department', 'mode' => 'summary', 'formulas' => $formulas]));
        $alphaLine = $summary['lines']->firstWhere('values.department', $alpha->name)['values'];
        $this->assertSame(160000.0, $alphaLine['f1']);
        $this->assertSame(200.0, $alphaLine['f2']);
        $detail = iterator_to_array($engine->csvRows($engine->run($engine->normalize($base + ['columns' => ['employee_code', 'gross_monthly'], 'group_by' => 'department', 'formulas' => array_slice($formulas, 0, 2)]), false)), false);
        $subtotal = collect($detail)->first(function ($row) {
            return strpos($row[0], 'Total for Report Alpha') === 0;
        });
        $this->assertSame(['Total for Report Alpha', '', '80000.00', '160000.00', '200'], $subtotal);

        // Saved with the report, order and formulas included.
        $this->post(route('payroll-reports.templates.store'), $base + ['template_name' => 'Arranged', 'columns' => ['f1', 'employee_code'], 'column_order' => '1', 'formulas' => array_slice($formulas, 0, 1)], $this->ajax())->assertOk();
        $saved = ReportTemplate::where('name', 'Arranged')->firstOrFail()->params;
        $this->assertSame(['f1', 'employee_code'], $saved['columns']);
        $this->assertTrue($saved['column_order']);
        $this->assertSame('[Monthly Salary] * 2', $saved['formulas'][0]['expr']);
        $this->get(route('payroll-reports.index', ['template' => ReportTemplate::where('name', 'Arranged')->value('id')]))
            ->assertOk()->assertSee('data-report-formulas', false)->assertSee('Double');
    }

    public function test_inside_other_shows_what_was_earned_and_monthly_shows_the_master_rate(): void
    {
        $cca = \App\Models\SalaryHead::where('code', 'cca')->firstOrFail();
        $cca->update(['is_other' => true]);
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'RPTH2', 'name' => 'Earned Inside',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000, 'other_monthly' => 1000,
            'heads' => [$cca->id => 3000]]);
        $this->markAttendance(self::MONTH, $employee);
        // Three working days absent: the heads are paid for fewer days.
        $absent = \Illuminate\Support\Facades\DB::table('attendance_entries')->where('employee_id', $employee->id)
            ->where('status', PayrollConstants::ATTENDANCE_PRESENT)->orderBy('attendance_date')->limit(3)->pluck('id');
        \Illuminate\Support\Facades\DB::table('attendance_entries')->whereIn('id', $absent)->update(['status' => PayrollConstants::ATTENDANCE_ABSENT]);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => self::MONTH], $this->ajax())->assertOk();

        $salary = \App\Models\PayrollEmployee::where('employee_id', $employee->id)->latest('id')->firstOrFail();
        $this->assertGreaterThan(0, (float) $salary->lop_days, 'The absent days are unpaid');
        $parts = $salary->payslipEarnings()['other_parts'];
        $paysheet = $parts['head_cca'];

        $row = (new \App\Reports\Datasets\SalaryRegisterDataset())->rows(['month_from' => self::MONTH, 'month_to' => self::MONTH, 'salary_status' => 'all',
            'pf' => 'all', 'esic' => 'all', 'tds' => 'all', 'department' => [], 'employee' => [$employee->id], 'employee_status' => 'all'])
            ->firstWhere('employee_code', 'RPTH2');
        $this->assertEquals(3000, $row['m_cca'], 'Monthly salary by head: the Salary Master rate');
        $this->assertLessThan(3000, $row['c_cca'], 'Inside Other: earned for the paid days only');
        $this->assertEquals($paysheet, $row['c_cca'], 'Same as the paysheet');
        $this->assertEquals(1000, $row['m_other'], 'Other\'s own amount: the Salary Master rate');
        $this->assertLessThan(1000, $row[\App\Reports\Datasets\SalaryRegisterDataset::OTHER_OWN_KEY], 'Other\'s own amount inside Other: earned');
        $this->assertEquals($parts['other'], $row[\App\Reports\Datasets\SalaryRegisterDataset::OTHER_OWN_KEY], 'Same as the paysheet');
        $earned = $salary->payslipEarnings()['earned'];
        $this->assertEquals($earned['other'], $row['c_other'], 'Earnings Other: all of Other as earned, as on the paysheet');
        $this->assertEquals($earned['basic'], $row['c_basic'], 'Earnings Basic: earned, as on the paysheet');
        $this->assertLessThan(20000, $row['c_basic']);
        $this->assertEquals(20000, $row['basic_monthly'], 'Basic (monthly): the Salary Master rate');
        $this->assertEqualsWithDelta($row['earned_gross'], $row['c_basic'] + $row['c_da'] + $row['c_other'], 0.02, 'The earned parts add up to Earned Gross');
        $this->assertLessThan($row['other_monthly'], $row['c_other']);

        // The ready-made "Other Allowance Breakdown" lists every head inside Other from the master: monthly next to earned.
        $params = app(\App\Reports\ReportEngine::class)->normalize(config('payroll_reports.quick_reports.other_breakdown.params'));
        $columns = $params['columns'];
        $this->assertContains('c_other', $columns);
        $this->assertSame(array_search('m_cca', $columns, true) + 1, array_search('c_cca', $columns, true), 'CCA monthly then earned');
        $this->assertNotContains('@other_heads', $columns);
        $this->get(route('payroll-reports.index', ['quick' => 'other_breakdown']))->assertOk()->assertSee('Other Allowance Breakdown');
    }

    public function test_each_salary_head_and_what_other_is_made_of_have_their_own_columns(): void
    {
        $head = function (string $code) {
            return \App\Models\SalaryHead::where('code', $code)->firstOrFail();
        };
        $head('cca')->update(['is_other' => true]);
        $head('hra')->update(['is_other' => false]);
        $head('special_allowance')->update(['is_other' => true, 'is_active' => true]);
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'RPTH1', 'name' => 'Head Columns',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000, 'other_monthly' => 3000,
            'heads' => [$head('cca')->id => 1000, $head('hra')->id => 2000]]);
        $this->markAttendance(self::MONTH, $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => self::MONTH], $this->ajax())->assertOk();

        $register = new \App\Reports\Datasets\SalaryRegisterDataset();
        $columns = $register->columns();
        $this->assertSame('HRA (monthly)', $columns['m_hra']['label']);
        $this->assertSame('CCA (monthly)', $columns['m_cca']['label']);
        $this->assertSame('CCA (earned)', $columns['c_cca']['label']);
        $this->assertSame('Basic (earned)', $columns['c_basic']['label']);
        $this->assertSame('Special Allowance (earned)', $columns['c_special_allowance']['label'] ?? null, 'Every head marked Other in the master, even one nobody is paid');
        $this->assertArrayNotHasKey('m_basic', $columns, 'Basic and DA have their own columns already');
        $row = $register->rows(['month_from' => self::MONTH, 'month_to' => self::MONTH, 'salary_status' => 'all', 'pf' => 'all', 'esic' => 'all',
            'tds' => 'all', 'department' => [], 'employee' => [$employee->id], 'employee_status' => 'all'])->firstWhere('employee_code', 'RPTH1');
        $this->assertNotNull($row);
        $this->assertEquals(4000, $row['other_monthly'], 'Other 3,000 + CCA 1,000 (marked Other); HRA not');
        $this->assertEquals(1000, $row['m_cca']);
        $this->assertEquals(2000, $row['m_hra']);
        $this->assertEquals(3000, $row['m_other']);
        $this->assertEquals(0, $row['m_special_allowance'], 'A head the employee does not have is 0');
        $this->assertEquals(26000, $row['gross_monthly']);
        $this->assertEquals(1000, $row['c_cca'], 'CCA paid this month, on its own');
        $this->assertSame(0.0, $row['c_special_allowance'], 'A head marked Other the employee was not paid is 0');
        $this->assertStringEndsWith('(own amount) (earned)', $columns['c_other_own']['label'] ?? '');
        $this->assertEquals(3000, $row['c_other_own'], 'Other\'s own amount, full month');
        $this->assertEquals(4000, $row['c_other'], 'Other still has CCA inside it');
        $this->assertEquals(2000, $row['c_hra']);

        $structure = new \App\Reports\Datasets\SalaryStructureDataset();
        $this->assertSame('CCA (monthly)', $structure->columns()['head_cca']['label']);
        $line = $structure->rows(['as_on' => '2025-06-30', 'salary_state' => 'all', 'pf' => 'all', 'esic' => 'all', 'tds' => 'all',
            'department' => [], 'employee' => [$employee->id], 'employee_status' => 'all'])->firstWhere('employee_code', 'RPTH1');
        $this->assertEquals(4000, $line['other_monthly']);
        $this->assertEquals(1000, $line['head_cca']);
        $this->assertEquals(3000, $line['other']);
        $this->assertEquals(2000, $line['head_hra']);

        // Employee 360: each Salary Master head under Current salary.
        $engine = app(ReportEngine::class);
        $overview = $engine->dataset('employee_overview')->columns();
        $this->assertSame('HRA / Month', $overview['head_month_hra']['label']);
        $this->assertSame('Current salary', $overview['head_month_cca']['section']);
        $result = $engine->run($engine->normalize(['dataset' => 'employee_overview', 'month_to' => self::MONTH, 'employees' => [$employee->id],
            'columns' => ['employee_code', 'other_monthly', 'head_month_hra', 'head_month_cca', 'head_month_other', 'head_month_special_allowance']]), false);
        $values = $result['lines']->first(function ($line) {
            return $line['values']['employee_code'] === 'RPTH1';
        })['values'];
        $this->assertEquals(4000, $values['other_monthly']);
        $this->assertEquals(2000, $values['head_month_hra']);
        $this->assertEquals(1000, $values['head_month_cca']);
        $this->assertEquals(3000, $values['head_month_other']);
        $this->assertEquals(0, $values['head_month_special_allowance']);
    }

    public function test_salary_register_can_be_shown_as_a_paysheet_of_several_months(): void
    {
        [$people] = $this->payrollData();
        $this->markAttendance('2025-05');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-05'])->assertRedirect()->assertSessionHasNoErrors();
        $picked = [$people['RPT02']->id, $people['RPT01']->id];
        $input = ['dataset' => 'salary_register', 'layout' => 'paysheet', 'month_from' => '2025-05', 'month_to' => self::MONTH, 'employees' => $picked];

        $engine = app(ReportEngine::class);
        $params = $engine->normalize($input);
        $this->assertSame('paysheet', $params['layout']);
        $this->assertSame('table', $engine->normalize(['dataset' => 'employee_overview', 'layout' => 'paysheet'])['layout'], 'Only the Salary Register');
        $data = $engine->paysheet($params);

        // Each employee's months one under the other, employees in Sr. No. order.
        $this->assertSame(['RPT01 May 2025', 'RPT01 Jun 2025', 'RPT02 May 2025', 'RPT02 Jun 2025'], $data['sheet']->map(function ($line) {
            return $line['employee']->employee_code . ' ' . $line['month_label'];
        })->all());
        $this->assertSame('EMPLOYEE PAYSHEET FROM MAY 2025 TO JUNE 2025', $data['sheetHeading']);
        $this->assertSame(2, $data['months']);
        // Same amounts as each month's Paysheet.
        $paysheets = app(\App\Repositories\PaysheetRepository::class);
        foreach ($data['sheet'] as $line) {
            $own = $paysheets->forRun($line['row']->run, false, null, null, '')['sheet']->first(function ($runLine) use ($line) {
                return $runLine['row']->id === $line['row']->id;
            });
            $this->assertEquals($own['gross'], $line['gross']);
            $this->assertEquals($own['net'], $line['net']);
            $this->assertEquals($own['earn'], $line['earn']);
        }
        $this->assertEquals(round($data['sheet']->sum('net'), 2), $data['totals']['net']);
        $this->assertEquals(round($data['sheet']->sum('gross'), 2), $data['totals']['gross']);

        // On screen: month where SL No. is, the Paysheet's columns, Download and Print.
        $html = $this->getJson(route('payroll-reports.preview', $input), $this->ajax())->assertOk()->json('html');
        $this->assertStringContainsString('data-col-table="report-paysheet-v1"', $html);
        $this->assertStringContainsString('<div data-line="0">Month</div>', $html);
        $this->assertStringContainsString('<div data-line="0">May 2025</div>', $html);
        $this->assertStringContainsString('TOTAL (2 employees, 4 lines)', $html);
        $this->assertStringContainsString('data-col-download="xlsx_flat"', $html);
        $this->assertStringContainsString('data-print-table', $html);
        $this->assertStringNotContainsString('RPT03', $html, 'Only the employees picked');
        // Search and the other filters still apply.
        $this->assertStringNotContainsString('(RPT02)', $this->getJson(route('payroll-reports.preview', $input + ['search' => 'RPT01']), $this->ajax())->json('html'));
        // The page opened with the report (saved report / link) shows the paysheet too.
        $this->get(route('payroll-reports.index', $input + ['run' => 1]))->assertOk()->assertSee('data-col-table="report-paysheet-v1"', false)
            ->assertSee('data-report-layout', false);

        // Excel as the sheet, and the PDF's heading.
        $this->get(route('payroll-reports.export', $input + ['format' => 'xlsx', 'cols' => 'sl,employee,gross,net']))->assertOk();
        $task = \App\Models\BackgroundTask::latest('id')->first();
        $this->assertSame('Paysheet-2025-05-to-2025-06.xlsx', $task->file_name);
        $zip = new \ZipArchive();
        $zip->open(storage_path('app/' . $task->file_path));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml') . $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        $this->assertStringContainsString('EMPLOYEE PAYSHEET FROM MAY 2025 TO JUNE 2025', $xml);
        $this->assertStringContainsString('May 2025', $xml);
        $this->assertStringContainsString('TOTAL (2 employees, 4 lines)', $xml);
        $groups = \App\Support\PaysheetColumns::groups($data['sheet'], $data['totals'], $data['leaveCodes']);
        $pdf = view('payroll.paysheet-pdf', $data + ['groups' => $groups, 'keys' => array_keys($groups), 'monthLabel' => $data['sheetTitle'],
            'printedOn' => now(), 'pageSize' => 'a4 landscape', 'pageWidthMm' => 277, 'pageHeightMm' => 190])->render();
        $this->assertStringContainsString('EMPLOYEE PAYSHEET FROM MAY 2025 TO JUNE 2025', $pdf);
        $this->assertStringContainsString('Paysheet May 2025 - Jun 2025', $pdf);

        // The Paysheet page of one month is as before.
        $run = $data['sheet']->first()['row']->run;
        $this->assertStringContainsString('EMPLOYEE PAYSHEET FOR THE MONTH MAY 2025', $this->get(route('payroll.runs.show', $run), $this->ajax())->getContent());
    }
}
