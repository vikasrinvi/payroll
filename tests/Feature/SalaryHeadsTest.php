<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Models\PayrollComponent;
use App\Models\PayrollEmployee;
use App\Models\SalaryHead;
use App\Models\User;
use App\Support\AmountInWords;
use App\Support\PayrollConstants;
use App\Support\SalaryStructure;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Salary Master is a rate master: every amount is a salary head (Basic, DA, HRA…) with its own
 * From / To history, entered as an amount or a % of Basic. Gross is never stored.
 */
class SalaryHeadsTest extends TestCase
{
    use DatabaseTransactions;

    private const MONTH = '2025-07';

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

    private function head(string $code): SalaryHead
    {
        return SalaryHead::where('code', $code)->firstOrFail();
    }

    private function employee(string $code = 'HEAD01'): Employee
    {
        return Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => $code,
            'name' => 'Head Test ' . $code,
            'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
            'esic_applicable' => false,
        ]);
    }

    /** Rows of one head of the employee, oldest first: [amount or rate%, from, to]. */
    private function history(Employee $employee, string $code): array
    {
        return EmployeeSalaryRate::where('employee_id', $employee->id)->where('salary_head_id', $this->head($code)->id)
            ->orderBy('effective_from')->get()
            ->map(function (EmployeeSalaryRate $rate) {
                return [$rate->rate !== null ? (float) $rate->rate . '%' : (float) $rate->amount, $rate->effective_from->toDateString(), optional($rate->effective_to)->toDateString()];
            })->all();
    }

    public function test_heads_are_saved_prefilled_and_used_in_salary_and_payslip(): void
    {
        $employee = $this->employee();
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', [
            'basic' => 20000, 'hra' => 8000, 'conveyance' => 1600, 'special_allowance' => 10400, 'electricity_charges' => 500,
        ]))->assertSessionHasNoErrors();

        $this->assertSame(5, EmployeeSalaryRate::where('employee_id', $employee->id)->count(), 'Blank heads are not stored');

        // "Add Salary" pre-fill returns every head.
        $this->getJson(route('salary-master.latest', $employee))
            ->assertJsonPath('salary.rates.' . $this->head('hra')->id . '.amount', 8000)
            ->assertJsonPath('salary.gross_monthly', 40000);

        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $row = PayrollEmployee::with(['items', 'employee', 'run.period'])->where('employee_id', $employee->id)->firstOrFail();
        $amounts = $row->items->pluck('amount', 'component_name')->map(function ($amount) {
            return (float) $amount;
        });

        $this->assertSame(8000.0, $amounts[$this->head('hra')->name]);
        $this->assertSame(1600.0, $amounts[$this->head('conveyance')->name]);
        $this->assertSame(500.0, $amounts[$this->head('electricity_charges')->name]);
        $this->assertFalse($amounts->has($this->head('cca')->name), 'Unused head is not shown');
        $this->assertEqualsWithDelta(40000, (float) $row->gross_pay, 0.01);
        $this->assertSame(40000.0, $row->monthlyGross(), 'Monthly gross of the month comes from the rates kept with it');
        // Only the employee's own PF and deductions reduce pay; employer PF / gratuity are company cost.
        $this->assertGreaterThan(0, $amounts['Employer PF'] ?? 0);
        $this->assertEqualsWithDelta(40000 - 1800 - 500 /* PF 12% of the 15,000 ceiling in 2025 */, (float) $row->net_pay, 0.01);

        $html = view('payroll.partials.payslip', ['payrollEmployee' => $row, 'showActions' => false])->render();
        $this->assertStringContainsString(__('messages.payslip.total_contributions', ['letter' => 'B']), $html);
        $this->assertStringContainsString(e(__('messages.payslip.deductions')), $html);
        $this->assertStringContainsString(AmountInWords::payslip($row->net_pay), $html);
        // Header: employee, bank and days columns; no company cost block, no "computer generated" line.
        $this->assertStringContainsString('keka-info-columns', $html);
        $this->assertStringContainsString('<label>Payment</label>', $html);
        $this->assertStringContainsString(__('messages.payslip.days_paid'), $html);
        $this->assertStringContainsString('<label>' . __('messages.payslip.leave_days') . '</label>', $html, 'All leave types in one Leave line');
        $this->assertStringNotContainsString('<label>' . \App\Models\LeaveType::where('code', 'CL')->value('name') . '</label>', $html);
        $this->assertStringNotContainsString('Employer PF', $html);
        $this->assertStringNotContainsString('computer generated', $html);
        $this->assertStringNotContainsString('Actual Payable Days', $html);
    }

    public function test_gross_is_the_total_of_the_add_heads_and_never_stored(): void
    {
        $employee = $this->employee();
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', [
            'basic' => 20000, 'da' => 1000, 'other' => 500, 'hra' => 25000, 'electricity_charges' => 500,
        ]) + ['gross_monthly' => 1])->assertSessionHasNoErrors();

        // Deduct heads are not part of it; whatever gross is sent is ignored.
        $this->assertSame(46500.0, SalaryStructure::at($employee, Carbon::parse('2025-03-01'))->gross_monthly);
        $this->assertFalse(Schema::hasTable('employee_salary_histories'));
        $this->assertFalse(Schema::hasColumn('employee_salary_rates', 'gross_monthly'));
        $this->assertFalse(Schema::hasColumn('employees', 'gross_monthly'));
        $this->assertFalse(Schema::hasColumn('payroll_employees', 'gross_monthly_snapshot'));

        // Basic is needed.
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-02-01', ['hra' => 1000]))
            ->assertSessionHasErrors('rates.' . $this->head('basic')->id . '.value');
    }

    public function test_each_head_keeps_its_own_history(): void
    {
        $employee = $this->employee();
        $first = ['basic' => 20000, 'da' => 1000, 'hra' => 8000, 'conveyance' => 1600];
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', $first))->assertSessionHasNoErrors();

        // Only HRA changes from June: the other heads keep their single row.
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-06-01', ['hra' => 9000] + $first))->assertSessionHasNoErrors();
        $this->assertSame([[20000.0, '2025-01-01', null]], $this->history($employee, 'basic'));
        $this->assertSame([[8000.0, '2025-01-01', '2025-05-31'], [9000.0, '2025-06-01', null]], $this->history($employee, 'hra'));

        // Conveyance left empty from September: it stops the day before.
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-09-01', ['conveyance' => '', 'hra' => 9000] + $first))->assertSessionHasNoErrors();
        $this->assertSame([[1600.0, '2025-01-01', '2025-08-31']], $this->history($employee, 'conveyance'));

        // Saved again on the same date: that row is corrected, not doubled.
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-06-01', ['hra' => 9500] + $first))->assertSessionHasNoErrors();
        $this->assertSame([8000.0, 9500.0], array_column($this->history($employee, 'hra'), 0));

        $july = SalaryStructure::forPeriod($employee, Carbon::parse('2025-07-01'), Carbon::parse('2025-07-31'));
        $this->assertSame(20000 + 1000 + 9500 + 1600.0, $july->gross_monthly);
        $october = SalaryStructure::forPeriod($employee, Carbon::parse('2025-10-01'), Carbon::parse('2025-10-31'));
        $this->assertSame(0.0, $october->amount('conveyance'));

        // One rate corrected by its pencil; two rows of a head may not overlap.
        $hra = EmployeeSalaryRate::where('employee_id', $employee->id)->where('salary_head_id', $this->head('hra')->id)->orderBy('effective_from')->firstOrFail();
        $this->put(route('salary-master.rates.update', $hra), ['rate_type' => 'amount', 'value' => 8200, 'effective_from' => '2025-01-01', 'effective_to' => '2025-05-31'])->assertSessionHasNoErrors();
        $this->assertSame(8200.0, (float) $hra->fresh()->amount);
        // The pencil can turn it into a % of Basic; Basic itself stays an amount.
        $this->put(route('salary-master.rates.update', $hra), ['rate_type' => 'percent', 'value' => 40, 'effective_from' => '2025-01-01', 'effective_to' => '2025-05-31'])->assertSessionHasNoErrors();
        $this->assertSame([40.0, null], [(float) $hra->fresh()->rate, $hra->fresh()->amount]);
        $basicRow = EmployeeSalaryRate::where('employee_id', $employee->id)->where('salary_head_id', $this->head('basic')->id)->firstOrFail();
        $this->put(route('salary-master.rates.update', $basicRow), ['rate_type' => 'percent', 'value' => 40, 'effective_from' => '2025-01-01', 'effective_to' => ''])->assertSessionHasErrors('rate_type');
        $this->put(route('salary-master.rates.update', $hra), ['rate_type' => 'amount', 'value' => 8200, 'effective_from' => '2025-01-01', 'effective_to' => ''])->assertSessionHasErrors('effective_from');
    }

    public function test_a_head_can_be_a_percent_of_basic(): void
    {
        $employee = $this->employee();
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', ['basic' => 20000, 'hra' => [40, 'percent']]))->assertSessionHasNoErrors();
        $this->assertSame([['40%', '2025-01-01', null]], $this->history($employee, 'hra'));
        $this->assertSame(8000.0, SalaryStructure::at($employee, Carbon::parse('2025-03-01'))->amount('hra'));

        // An increment of Basic moves the HRA with it, without a new HRA row.
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-04-01', ['basic' => 25000, 'hra' => [40, 'percent']]))->assertSessionHasNoErrors();
        $this->assertCount(1, $this->history($employee, 'hra'));
        $april = SalaryStructure::at($employee, Carbon::parse('2025-04-15'));
        $this->assertSame(10000.0, $april->amount('hra'));
        $this->assertSame(35000.0, $april->gross_monthly);
    }

    public function test_head_master_adds_a_head_shown_inside_other(): void
    {
        $this->post(route('salary-master.heads.store'), ['name' => 'Washing Allowance', 'sequence' => 75, 'add_deduct' => SalaryHead::ADD, 'is_other' => 1])->assertSessionHasNoErrors();
        $washing = SalaryHead::where('name', 'Washing Allowance')->firstOrFail();
        $this->assertSame('washing_allowance', $washing->code);
        $this->assertTrue(PayrollComponent::where('formula', 'head_washing_allowance')->exists(), 'It gets its payroll rule');
        $this->get(route('salary-master.index'))->assertOk()->assertSee('name="rates[' . $washing->id . '][value]"', false);

        $employee = $this->employee();
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', ['basic' => 20000, 'washing_allowance' => 1000]))->assertSessionHasNoErrors();
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $row = PayrollEmployee::with(['items', 'run.period'])->where('employee_id', $employee->id)->firstOrFail();

        // Paid as its own line, but the payslip and paysheet show it inside Other.
        $this->assertSame(1000.0, (float) $row->items->firstWhere('component_name', 'Washing Allowance')->amount);
        $earnings = $row->payslipEarnings();
        $this->assertEqualsWithDelta(1000, $earnings['earned']['other'], 0.01);
        $this->assertArrayNotHasKey('head_washing_allowance', $earnings['earned']);
        // Salary Master shows it by its own name.
        $this->getJson(route('salary-master.table', ['search' => 'HEAD01']), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Washing Allowance');

        // Built-in heads cannot be removed.
        $this->delete(route('salary-master.heads.destroy', $this->head('basic')))->assertSessionHasErrors('salary_head');
    }

    public function test_a_head_in_use_can_be_removed_and_its_history_stays(): void
    {
        $this->post(route('salary-master.heads.store'), ['name' => 'Washing Allowance', 'sequence' => 75, 'add_deduct' => SalaryHead::ADD])->assertSessionHasNoErrors();
        $washing = SalaryHead::where('name', 'Washing Allowance')->firstOrFail();
        $employee = $this->employee();
        $other = $this->employee('HEAD02');
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', ['basic' => 20000, 'washing_allowance' => 1000]))->assertSessionHasNoErrors();
        $this->post(route('salary-master.store'), $this->salaryForm($other, '2025-01-01', ['basic' => 15000]))->assertSessionHasNoErrors();
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $paid = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->put(route('payroll.employees.settle', $paid))->assertSessionHasNoErrors();
        $untouched = PayrollEmployee::where('employee_id', $other->id)->firstOrFail();

        // The list offers Remove with a warning, even though it is used.
        $html = $this->getJson(route('tables.rows', 'salary_heads') . '?search=Washing')->json('html');
        $this->assertStringContainsString(route('salary-master.heads.destroy', $washing), $html);

        $this->delete(route('salary-master.heads.destroy', $washing))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($washing);
        $this->assertSoftDeleted(PayrollComponent::withTrashed()->where('formula', 'head_washing_allowance')->firstOrFail());

        // History stays: the rate row, the transferred salary's line and its payslip.
        $this->assertSame(1, \App\Models\EmployeeSalaryRate::where('salary_head_id', $washing->id)->count());
        $this->assertSame(1000.0, (float) $paid->fresh()->items->firstWhere('component_name', 'Washing Allowance')->amount);
        $this->assertStringContainsString('Washing Allowance', $this->get(route('salary-master.history', $employee))->getContent());
        // From now on it is not part of the salary.
        $this->assertSame(20000.0, \App\Support\SalaryStructure::at($employee, \Carbon\Carbon::parse('2025-09-15'))->gross_monthly);
        // Only the employees who had it are recalculated: another employee's salary is not touched.
        $this->assertEquals($untouched->updated_at, $untouched->fresh()->updated_at);
    }

    public function test_each_head_can_start_on_its_own_date_and_dates_must_be_real(): void
    {
        $employee = $this->employee();
        $hra = $this->head('hra')->id;

        // A typing slip like 4444, or a date before joining, is refused.
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '4444-07-04', ['basic' => 20000]))->assertSessionHasErrors('effective_from');
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2024-12-01', ['basic' => 20000]))->assertSessionHasErrors('effective_from');
        $form = $this->salaryForm($employee, '2025-01-01', ['basic' => 20000, 'hra' => 8000]);
        $form['rates'][$hra]['from'] = '4444-01-01';
        $this->post(route('salary-master.store'), $form)->assertSessionHasErrors("rates.$hra.from");

        // HRA from its own date; Basic from the form's Effective From.
        $form['rates'][$hra]['from'] = '2025-03-01';
        $this->post(route('salary-master.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([[20000.0, '2025-01-01', null]], $this->history($employee, 'basic'));
        $this->assertSame([[8000.0, '2025-03-01', null]], $this->history($employee, 'hra'));

        // The pencil also refuses such a date.
        $row = EmployeeSalaryRate::where('employee_id', $employee->id)->where('salary_head_id', $hra)->firstOrFail();
        $this->put(route('salary-master.rates.update', $row), ['rate_type' => 'amount', 'value' => 8000, 'effective_from' => '2025-03-01', 'effective_to' => '4444-07-03'])
            ->assertSessionHasErrors('effective_to');
    }

    public function test_effective_from_above_is_only_needed_for_the_first_salary(): void
    {
        $employee = $this->employee();
        $hra = $this->head('hra')->id;
        $noDate = function (array $amounts) use ($employee) {
            return $this->salaryForm($employee, '', $amounts);
        };

        // First salary: the date above is needed.
        $this->post(route('salary-master.store'), $noDate(['basic' => 20000]))->assertSessionHasErrors('effective_from');
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', ['basic' => 20000]))->assertSessionHasNoErrors();

        // Later: a changed head without a date of its own is refused…
        $this->post(route('salary-master.store'), $noDate(['basic' => 20000, 'hra' => 8000]))->assertSessionHasErrors("rates.$hra.from");

        // …with its own date it is saved, and the unchanged Basic needs no date.
        $form = $noDate(['basic' => 20000, 'hra' => 8000]);
        $form['rates'][$hra]['from'] = '2025-05-01';
        $this->post(route('salary-master.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([[20000.0, '2025-01-01', null]], $this->history($employee, 'basic'));
        $this->assertSame([[8000.0, '2025-05-01', null]], $this->history($employee, 'hra'));
    }

    public function test_inactive_head_leaves_the_form_and_the_salary(): void
    {
        $employee = $this->employee();
        $hra = $this->head('hra');
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', ['basic' => 20000, 'hra' => 8000]))->assertSessionHasNoErrors();
        $edit = function (SalaryHead $head, int $active) {
            return $this->put(route('salary-master.heads.update', $head), ['name' => $head->name, 'sequence' => $head->sequence, 'add_deduct' => $head->add_deduct, 'is_active' => $active]);
        };

        $edit($hra, 0)->assertSessionHasNoErrors();
        $this->get(route('salary-master.index'))->assertOk()->assertDontSee('name="rates[' . $hra->id . '][value]"', false);
        $this->assertSame(20000.0, SalaryStructure::at($employee, Carbon::parse('2025-07-15'))->gross_monthly, 'Not part of the salary');
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $row = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail();
        $this->assertNull($row->items->firstWhere('component_name', 'HRA'), 'Not paid');
        $this->assertCount(1, $this->history($employee, 'hra'), 'Its history is kept');

        // Active again: back in the form and in the salary.
        $edit($hra->fresh(), 1)->assertSessionHasNoErrors();
        $this->assertSame(28000.0, SalaryStructure::at($employee, Carbon::parse('2025-07-15'))->gross_monthly);

        // Built-in heads stay active.
        $edit($this->head('da'), 0)->assertSessionHasNoErrors();
        $this->assertTrue($this->head('da')->is_active);
    }

    public function test_heads_list_has_search_filters_and_pages(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->get(route('salary-master.index'))->assertOk()->assertSee('data-server-table="salary_heads"', false);

        $html = $this->getJson(route('tables.rows', ['table' => 'salary_heads', 'search' => 'Electricity']), $ajax)->assertOk()->json('html');
        $this->assertStringContainsString('Electricity Charges', $html);
        $this->assertStringNotContainsString('Conveyance', $html);

        $deduct = $this->getJson(route('tables.rows', ['table' => 'salary_heads', 'f_add_deduct' => [SalaryHead::DEDUCT]]), $ajax)->json('html');
        $this->assertStringContainsString($this->head('tds')->name, $deduct);
        $this->assertStringNotContainsString('>Basic<', $deduct);
    }

    public function test_deduct_head_marked_other_is_shown_in_other_expense(): void
    {
        $this->post(route('salary-master.heads.store'), ['name' => 'Canteen', 'sequence' => 138, 'add_deduct' => SalaryHead::DEDUCT, 'is_other' => 1])->assertSessionHasNoErrors();
        $canteen = SalaryHead::where('name', 'Canteen')->firstOrFail();
        $this->assertSame('Other Expense', $canteen->shownIn());
        $this->assertSame('Other', $this->head('cca')->shownIn());
        $this->getJson(route('tables.rows', ['table' => 'salary_heads', 'search' => 'Canteen']), ['X-Requested-With' => 'XMLHttpRequest'])->assertSee('Other Expense');

        $employee = $this->employee();
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', ['basic' => 20000, 'other_expense' => 300, 'canteen' => 200]))->assertSessionHasNoErrors();
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertSessionHasNoErrors();
        $row = PayrollEmployee::with(['items', 'employee', 'run.period'])->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame(200.0, (float) $row->items->firstWhere('component_name', 'Canteen')->amount, 'Cut as its own line');

        // The payslip shows one Other Expense line of 500, not Canteen.
        $html = view('payroll.partials.payslip', ['payrollEmployee' => $row, 'showActions' => false])->render();
        $this->assertStringContainsString('500.00', $html);
        $this->assertStringNotContainsString('Canteen', $html);

        // The paysheet too.
        $view = $this->get(route('payroll.runs.show', $row->payroll_run_id))->assertOk()->getContent();
        // Under Other Deductions as an amount only, no head name in front.
        $this->assertStringContainsString('<div data-line="0">Other</div><div data-line="1">Deductions</div>', $view);
        $this->assertMatchesRegularExpression('#<div data-line="\d+">500\.00</div>#', $view);
        $this->assertStringNotContainsString($this->head('other_expense')->name . ': ', $view);
        $this->assertSame(500.0, SalaryStructure::at($employee, Carbon::parse('2025-03-01'))->reportParts()['other_expense']);
    }

    public function test_row_shows_first_five_current_first_and_view_more_shows_all(): void
    {
        $employee = $this->employee();
        $basic = $this->head('basic')->id;
        // Basic: ended, current (today is 5 Aug 2025) and upcoming; HRA: ended rows month by month.
        foreach ([['2025-01-01', '2025-03-31', 18000], ['2025-04-01', '2025-09-30', 20000], ['2025-10-01', null, 22000]] as [$from, $to, $amount]) {
            EmployeeSalaryRate::create(['employee_id' => $employee->id, 'salary_head_id' => $basic, 'amount' => $amount, 'effective_from' => $from, 'effective_to' => $to]);
        }
        foreach (range(1, 8) as $month) {
            EmployeeSalaryRate::create(['employee_id' => $employee->id, 'salary_head_id' => $this->head('hra')->id, 'amount' => 1000 + $month,
                'effective_from' => sprintf('2025-%02d-01', $month), 'effective_to' => Carbon::create(2025, $month, 1)->endOfMonth()->toDateString()]);
        }
        $this->app->terminate();

        $row = $this->getJson(route('salary-master.table', ['search' => 'HEAD01']), ['X-Requested-With' => 'XMLHttpRequest'])->json('html');
        $this->assertStringContainsString('Showing 5 of 11', $row, 'Head-wise: 5 shown, the real count');
        $this->assertStringContainsString(route('salary-master.history', $employee), $row);
        $this->assertStringContainsString('>11<', str_replace(' ', '', strip_tags($row, '<span>')), 'History badge counts every rate');
        // Current first, then Upcoming, then the ended ones.
        $headWise = substr($row, strpos($row, 'Head-wise history'));
        $this->assertLessThan(strpos($headWise, '22,000.00'), strpos($headWise, '20,000.00'), 'Current before upcoming');
        $this->assertLessThan(strpos($headWise, '22,000.00'), strpos($headWise, '1,008.00'), 'August HRA is current too');
        $this->assertLessThan(strpos($headWise, '1,007.00'), strpos($headWise, '22,000.00'), 'Upcoming before ended');
        $this->assertStringNotContainsString('1,001.00', $headWise, 'Only the first 5');

        // View more: every row of this employee, 10 per page.
        $page = $this->get(route('salary-master.history', $employee))->assertOk()->getContent();
        $this->assertStringContainsString('Showing 10 of 11', $page);
        $this->assertStringContainsString('rates_page=2', $page);
        $second = $this->get(route('salary-master.history', [$employee, 'rates_page' => 2]))->assertOk()->getContent();
        $this->assertStringContainsString('Showing 1 of 11', $second);
        $this->assertStringContainsString('1,001.00', $second, 'The oldest row on the last page');
    }

    public function test_amount_in_words_matches_payslip_style(): void
    {
        $this->assertSame('Rupees Forty Thousand and Twenty Six only', AmountInWords::payslip(40026));
        $this->assertSame('Rupees One Thousand Five Hundred only', AmountInWords::payslip(1500));
        $this->assertSame('Rupees One Lakh Thirteen Thousand Six Hundred and Forty Three only', AmountInWords::payslip(113643));
        $this->assertSame('Rupees Twelve and Fifty Paise only', AmountInWords::payslip(12.5));
    }
}
