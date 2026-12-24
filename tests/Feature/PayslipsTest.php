<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Services\PdfRenderer;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Payroll → Payslips: find transferred salaries by employee ID range and months, print many in one PDF. */
class PayslipsTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    /** HTML the PDF was made from (the fake renderer keeps it). */
    private ?string $printed = null;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());

        $test = $this;
        $this->app->instance(PdfRenderer::class, new class($test) extends PdfRenderer {
            private $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function render(string $html, string $key, int $timeoutSeconds = 60): string
            {
                $this->test->keepPrinted($html);
                $path = tempnam(sys_get_temp_dir(), 'slip');
                file_put_contents($path, '%PDF-1.4 test');

                return $path;
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function keepPrinted(string $html): void
    {
        $this->printed = $html;
    }

    /** Employee with a transferred salary for each month given. */
    private function paidEmployee(string $code, array $months): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => "Slip $code",
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000]);
        foreach ($months as $month) {
            $this->markAttendance($month, $employee);
            $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => $month], self::AJAX)->assertOk();
        }
        PayrollEmployee::where('employee_id', $employee->id)->update(['status' => PayrollConstants::PAYROLL_PAID]);

        return $employee;
    }

    private function tableHtml(array $input): string
    {
        return $this->getJson(route('tables.rows', 'payslips') . '?' . http_build_query($input))->assertOk()->json('html');
    }

    public function test_page_lists_draft_and_transferred_salaries_by_id_range_months_and_status(): void
    {
        $this->paidEmployee('90001', ['2025-07', '2025-08']);
        $this->paidEmployee('90002', ['2025-07']);
        $this->paidEmployee('90015', ['2025-07']);
        // Not transferred yet: still listed, marked Draft.
        $draft = Employee::where('employee_code', '90002')->firstOrFail();
        PayrollEmployee::where('employee_id', $draft->id)->update(['status' => PayrollConstants::PAYROLL_DRAFT]);

        $page = $this->get(route('payroll.payslips.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-server-table="payslips"', $page);
        $this->assertStringContainsString('name="code_from"', $page);
        $this->assertStringContainsString('name="month_to"', $page);
        $this->assertStringContainsString('data-month-range', $page, 'Months from one calendar');
        $this->assertStringContainsString('>Employee ID</label>', $page);
        $this->assertStringContainsString('>Month</label>', $page);
        $this->assertStringContainsString('data-st-select-all', $page);
        $this->assertStringContainsString('data-print-option="slips_per_page"', $page);
        $this->assertStringContainsString('data-plain="3" data-details="2"', $page, '3 on a page; 2 with details');
        preg_match('/id="payslipPerPage".*?<\/select>/s', $page, $perPage);
        $this->assertSame(['2', '3'], preg_match_all('/<option value="(\d+)"/', $perPage[0], $values) ? $values[1] : [], 'Only 2 or 3 on a page');
        $this->assertStringContainsString('Legal (216', $page);

        $html = $this->tableHtml(['code_from' => '90001', 'code_to' => '90010']);
        $this->assertSame(3, substr_count($html, 'data-st-row-select'), '90001 for July and August, 90002 draft; 90015 is outside');
        $this->assertStringNotContainsString('Slip 90015', $html);
        $this->assertStringContainsString('>Draft</span>', $html);
        $this->assertStringContainsString('>Transferred</span>', $html);

        $html = $this->tableHtml(['code_from' => '90001', 'code_to' => '90010', 'f_status' => [PayrollConstants::PAYROLL_DRAFT]]);
        $this->assertSame(1, substr_count($html, 'data-st-row-select'), 'Status filter: drafts only');
        $this->assertStringContainsString('Slip 90002', $html);

        $html = $this->tableHtml(['code_from' => '90001', 'code_to' => '90099', 'month_from' => '2025-07', 'month_to' => '2025-07']);
        $this->assertSame(3, substr_count($html, 'data-st-row-select'), 'July only: 90001, 90002 (draft) and 90015');
        $this->assertStringContainsString('Jul 2025', $html);
        $this->assertStringNotContainsString('Aug 2025', $html);
    }

    public function test_print_puts_the_chosen_number_of_payslips_on_each_sheet(): void
    {
        $one = $this->paidEmployee('90001', ['2025-07', '2025-08']);
        $this->paidEmployee('90002', ['2025-07']);
        $ids = PayrollEmployee::whereIn('employee_id', Employee::whereIn('employee_code', ['90001', '90002'])->pluck('id'))->pluck('id')->all();

        // Ticked payslips, 2 on one A4 sheet.
        $response = $this->get(route('payroll.payslips.print', ['ids' => $ids, 'slips_per_page' => 2, 'paper' => 'a4']));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('inline;', $response->headers->get('Content-Disposition'));
        $this->assertSame(3, substr_count($this->printed, 'class="slot"'));
        $this->assertSame(2, substr_count($this->printed, 'class="sheet"'), '3 payslips, 2 a sheet = 2 sheets');
        $this->assertStringContainsString('size: 210mm 297mm', $this->printed);
        $this->assertStringNotContainsString('counter(pages)', $this->printed, 'No "Page 1 of 1"');

        // Everything matching the table, 3 on a landscape Legal sheet.
        $this->get(route('payroll.payslips.print', ['table' => http_build_query(['code_from' => '90001', 'code_to' => '90001']), 'slips_per_page' => 3,
            'paper' => 'legal', 'orientation' => 'landscape']))->assertOk();
        $this->assertSame(2, substr_count($this->printed, 'class="slot"'), 'July and August of 90001');
        $this->assertSame(1, substr_count($this->printed, 'slot slot-empty'), 'The rest of the sheet stays empty');
        $this->assertStringContainsString('size: 356mm 216mm', $this->printed);
        $this->assertStringContainsString('Slip 90001', $this->printed);

        // Unknown choices fall back to the defaults (3 on A4); nothing matching is refused.
        $this->get(route('payroll.payslips.print', ['ids' => [$ids[0], $ids[1]], 'slips_per_page' => 9, 'paper' => 'b9']))->assertOk();
        $this->assertStringContainsString('size: 210mm 297mm', $this->printed);
        $this->assertSame(1, substr_count($this->printed, 'slot slot-empty'), 'Default: 3 on a page');
        // One payslip alone: the whole sheet, nothing left empty.
        $this->get(route('payroll.payslips.print', ['ids' => [$ids[0]], 'slips_per_page' => 3]))->assertOk();
        $this->assertStringContainsString('var PER_PAGE = 1;', $this->printed);
        $this->assertSame(0, substr_count($this->printed, 'slot slot-empty'));
        $this->get(route('payroll.payslips.print', ['table' => http_build_query(['code_from' => '99990'])]))->assertSessionHasErrors('ids');

        // The single download uses the same sheet.
        $this->get(route('payroll.employees.payslip.download', $ids[0]))->assertOk();
        $this->assertStringContainsString('class="sheet"', $this->printed);
        $this->assertStringContainsString($one->name, $this->printed);

        // A draft prints too, with no status on the payslip.
        $draft = PayrollEmployee::findOrFail($ids[0]);
        $draft->update(['status' => PayrollConstants::PAYROLL_DRAFT]);
        $this->get(route('payroll.payslips.print', ['ids' => [$draft->id]]))->assertOk();
        $this->assertStringNotContainsString('DRAFT', $this->printed);
        $this->assertStringContainsString($one->name, $this->printed);
    }

    public function test_payslip_shows_only_the_lines_this_salary_has_in_head_order(): void
    {
        $employee = $this->paidEmployee('90001', ['2025-07']);
        $row = PayrollEmployee::with(['items', 'employee', 'run.period'])->where('employee_id', $employee->id)->firstOrFail();
        $render = function () use ($row) {
            $row->load('items');

            return view('payroll.partials.payslip', ['payrollEmployee' => $row, 'showActions' => false])->render();
        };

        $html = $render();
        $this->assertStringContainsString('<span>Basic</span>', $html);
        $this->assertStringNotContainsString('<span>DA</span>', $html, 'No DA in this salary: no DA line');
        $this->assertStringContainsString(e(__('messages.payslip.deductions')), $html, 'Deductions always shown');
        $this->assertLessThan(strpos($html, '<label>Name</label>'), strpos($html, '<label>Employee ID</label>'), 'Employee ID first, then Name');
        $this->assertStringNotContainsString('Date Joined', $html);
        // Attendance is the 4th column on top; below, Salary shows the fixed monthly amount of the same heads.
        $this->assertStringContainsString('<label>Absent</label>', $html);
        $this->assertStringContainsString(e(__('messages.payslip.salary')), $html);
        $salary = \App\Support\PayslipData::for($row)['salary'];
        $this->assertSame(['Basic'], array_column($salary['lines'], 'name'));
        $this->assertEqualsWithDelta((float) $row->monthlyRate(\App\Models\SalaryHead::BASIC), $salary['lines'][0]['amount'], 0.01, 'Fixed amount, not earned');
        $this->assertStringContainsString(__('messages.payslip.total_salary') . '</span><strong>' . \App\Support\Money::format($salary['total']) . '</strong>', $html);
        // ESIC number only when ESIC is cut in this salary.
        $employee->update(['esic_ip_number' => '9988776655']);
        $row->setRelation('employee', $employee->fresh());
        $esic = $row->items->first(function ($item) {
            return ($item->meta['formula'] ?? '') === 'employee_esic_amount';
        });
        if ($esic && (float) $esic->amount > 0) {
            $this->assertStringContainsString('9988776655', $render(), 'ESIC cut: its number is shown');
            $esic->update(['amount' => 0]);
        }
        $this->assertStringNotContainsString('9988776655', $render(), 'No ESIC cut: no ESIC number');

        // Head master names the lines: rename Basic and the payslip follows.
        \App\Models\SalaryHead::where('code', 'basic')->update(['name' => 'Basic Pay']);
        $this->assertStringContainsString('<span>Basic Pay</span>', $render());

        $pf = $row->items->first(function ($item) {
            return ($item->meta['formula'] ?? '') === 'employee_pf_amount';
        });
        if ($pf && (float) $pf->amount > 0) {
            $this->assertStringContainsString(__('messages.payslip.total_contributions', ['letter' => 'B']), $html);
            $this->assertStringContainsString('( A - (B + C) )', $html);
            // No PF either: no contributions section, and the net is just "Net Salary Payable".
            $row->items()->whereIn('component_type', ['deduction', 'employer_contribution'])->update(['amount' => 0]);
            $row->items()->get()->each(function ($item) {
                if (in_array($item->meta['formula'] ?? '', ['employee_pf_amount', 'employee_esic_amount'], true)) {
                    $item->update(['amount' => 0]);
                }
            });
        }
        $html = $render();
        // No PF / ESIC: Contributions still shown, total 0.00; always A - (B + C).
        $this->assertStringContainsString(e(__('messages.payslip.contributions')), $html);
        $this->assertStringNotContainsString('Employee PF', $html);
        $this->assertStringContainsString(__('messages.payslip.total_contributions', ['letter' => 'B']) . '</span><strong>0.00</strong>', $html);
        $this->assertStringContainsString(__('messages.payslip.total_deductions', ['letter' => 'C']), $html);
        // Net payable column: formula and the amount in bold with "Rs.".
        $this->assertStringContainsString(__('messages.payslip.net_heading'), $html);
        $this->assertStringContainsString('( A - (B + C) )', $html, 'Formula in the box below');
        $this->assertMatchesRegularExpression('/keka-net-amount">Rs\. [0-9,]+\.[0-9]{2}</', $html);
        $this->assertStringContainsString('<label>' . __('messages.payslip.month_days') . '</label>', $html);
        // A line with no value (this employee has no department, PAN or bank) is left out; no round off line.
        $this->assertStringNotContainsString('<label>Department</label>', $html);
        $this->assertStringNotContainsString('<label>PAN</label>', $html);
        $this->assertStringContainsString('<label>Payment</label>', $html);
        $this->assertStringNotContainsString(__('messages.payslip.round_off_short'), $html);
        $this->assertStringContainsString('keka-net-words', $html, 'Net in words with its label in the middle');
    }

    public function test_transferred_payslip_is_frozen_when_heads_or_employee_change_later(): void
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => '90050', 'name' => 'Frozen Slip',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'bank_name' => 'Old Bank']);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $render = function () use ($row) {
            return view('payroll.partials.payslip', ['payrollEmployee' => $row->fresh(), 'showActions' => false])->render();
        };

        // Transfer: the payslip is saved as it is now.
        $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(PayrollConstants::PAYROLL_PAID, (int) $row->status);
        $this->assertSame('Frozen Slip', $row->payslip_snapshot['employee']['name']);
        $before = $render();
        $this->assertStringContainsString('<span>Basic</span>', $before);

        // Later changes: head renamed, employee renamed, bank changed, company name changed.
        \App\Models\SalaryHead::where('code', 'basic')->update(['name' => 'Basic Pay']);
        $employee->update(['name' => 'Renamed Person', 'bank_name' => 'New Bank']);
        app(\App\Repositories\SettingRepository::class)->save(['report_company_name' => 'Another Company']);

        $after = $render();
        $this->assertSame($before, $after, 'A transferred payslip never changes');
        $this->assertStringContainsString('Frozen Slip', $after);
        $this->assertStringContainsString('Old Bank', $after);
        $this->assertStringNotContainsString('Basic Pay', $after);

        // Taken back to draft: built fresh, so it follows the masters again.
        $row->update(['status' => PayrollConstants::PAYROLL_DRAFT]);
        $this->assertNull($row->fresh()->payslip_snapshot);
        $draft = $render();
        $this->assertStringContainsString('Renamed Person', $draft);
        $this->assertStringContainsString('<span>Basic Pay</span>', $draft);
        \Illuminate\Support\Facades\Cache::forget('app_settings');
    }

    public function test_payslip_details_open_other_and_other_expense_into_their_heads(): void
    {
        $head = function (string $code) {
            return \App\Models\SalaryHead::where('code', $code)->firstOrFail();
        };
        // Whatever the head master says (HRA not marked "Other" here), the payslip puts every Add head
        // but Basic / DA inside Other, and every added Deduct head inside Other Expense.
        $head('cca')->update(['is_other' => true]);
        $head('hra')->update(['is_other' => false]);
        $head('colony')->update(['is_other' => false]);
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => '90060', 'name' => 'Detail Slip',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000, 'other_monthly' => 3000,
            'other_expense_monthly' => 400, 'loan_amount_monthly' => 250, 'heads' => [$head('cca')->id => 1000, $head('hra')->id => 2000, $head('colony')->id => 600]]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $row = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail();

        $plain = view('payroll.partials.payslip', ['payrollEmployee' => $row, 'showActions' => false])->render();
        $this->assertStringContainsString('<span>Other</span>', $plain);
        $this->assertStringNotContainsString($head('cca')->name, $plain, 'By default Other stays one line');
        $this->assertStringNotContainsString($head('colony')->name, $plain);
        $this->assertStringNotContainsString('<span>' . $head('loan_amount')->name . '</span>', $plain, 'Advance is inside Other Expense too');
        $this->assertStringContainsString('<span>' . $head('other_expense')->name . '</span><strong>1,250.00</strong>', $plain, '400 + Colony 600 + Advance 250');
        $this->assertStringNotContainsString('<span>HRA</span>', $plain, 'HRA is inside Other too');
        $this->assertStringContainsString('<span>Other</span><strong>6,000.00</strong>', $plain, 'Other = Other 3,000 + HRA 2,000 + CCA 1,000');

        $detailed = view('payroll.partials.payslip', ['payrollEmployee' => $row, 'showActions' => false, 'showDetails' => true])->render();
        $this->assertStringContainsString('<span>Other</span>', $detailed, 'Other line itself stays');
        $this->assertStringContainsString('<span>' . $head('cca')->name . '</span><strong>1,000.00</strong>', $detailed);
        $this->assertStringContainsString('<span>Other</span><strong>3,000.00</strong>', $detailed, 'Its own Other rate inside');
        $this->assertStringContainsString('<span>HRA</span><strong>2,000.00</strong>', $detailed);
        $this->assertStringContainsString('<span>' . $head('colony')->name . '</span><strong>600.00</strong>', $detailed);
        $this->assertStringContainsString('<span>' . $head('loan_amount')->name . '</span><strong>250.00</strong>', $detailed);

        // On the Payslips page: ticked = details, not ticked = as usual.
        $this->assertStringContainsString('data-print-check="details"', $this->get(route('payroll.payslips.index'))->getContent());
        $this->get(route('payroll.payslips.print', ['ids' => [$row->id], 'details' => 1]))->assertOk();
        $this->assertStringContainsString($head('cca')->name, $this->printed);
        $this->get(route('payroll.payslips.print', ['ids' => [$row->id]]))->assertOk();
        $this->assertStringNotContainsString($head('cca')->name, $this->printed);
    }

    public function test_payslip_has_no_department_line(): void
    {
        $department = \App\Models\Department::create(['company_id' => optional(Employee::first())->company_id, 'code' => 'SLIPD', 'name' => 'Slip Dept Shown Nowhere', 'status' => 1]);
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'department_id' => $department->id, 'employee_code' => '90071',
            'name' => 'Dept Slip', 'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $row = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail();

        // The employee has a department, but the payslip does not show it (screen, print and PDF use this view).
        $html = view('payroll.partials.payslip', ['payrollEmployee' => $row, 'showActions' => false])->render();
        $this->assertStringContainsString('90071', $html);
        $this->assertStringNotContainsString('<label>Department</label>', $html);
        $this->assertStringNotContainsString('Slip Dept Shown Nowhere', $html);
        // A small note at the very bottom.
        $this->assertStringContainsString('<div class="keka-system-note">' . e(__('messages.payslip.system_note')) . '</div>', $html);
    }
}
