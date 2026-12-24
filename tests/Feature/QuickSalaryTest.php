<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Models\SalaryHead;
use App\Models\User;
use App\Support\PayrollConstants;
use App\Support\SalaryStructure;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Quick Salary: all employees in one table, one column per head, changed cells saved from one date. */
class QuickSalaryTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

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

    private function head(string $code): int
    {
        return SalaryHead::where('code', $code)->value('id');
    }

    private function employee(string $code, ?float $basic = null): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => "Quick $code",
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        if ($basic) {
            $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => $basic, 'heads' => [$this->head('hra') => 4000]]);
        }

        return $employee;
    }

    /** $rows: employee id => cells, or => ['from' => row date, 'cells' => cells]. */
    private function save(array $rows, string $from = '2025-09-01')
    {
        $rows = array_map(function ($row) {
            return isset($row['cells']) ? $row : ['from' => '', 'cells' => $row];
        }, $rows);

        return $this->postJson(route('salary-master.quick.save'), ['effective_from' => $from, 'rows_json' => json_encode($rows)], self::AJAX);
    }

    public function test_page_lists_every_working_employee_with_every_head(): void
    {
        $this->employee('QS1', 20000);
        $html = $this->get(route('salary-master.quick'))->assertOk()->getContent();

        $this->assertStringContainsString('Quick QS1', $html);
        foreach (['basic', 'da', 'hra', 'tds'] as $code) {
            $this->assertStringContainsString(e(SalaryHead::where('code', $code)->value('name')), $html);
        }
        $this->assertStringContainsString('data-qs-head="' . $this->head('hra') . '"', $html);
        $this->assertStringContainsString('data-original="4000"', $html, 'Current HRA is filled in');
        $this->assertStringContainsString('24,000.00', $html, 'Gross of the row');
        // Column chooser: asked on opening and on the Columns button, one entry per head.
        $this->assertStringContainsString('data-qs-columns-modal', $html);
        $this->assertStringContainsString('data-qs-col="' . $this->head('hra') . '"', $html);
        $this->assertStringContainsString('value="' . $this->head('hra') . '" data-qs-pick>', $html);
        $this->assertStringContainsString('data-qs-col-check', $html);
        // Last columns: what is cut and what reaches the account.
        foreach (['Employee PF', 'ESIC', 'Total Deduct', 'Net to Account'] as $column) {
            $this->assertStringContainsString($column, $html);
        }
        $this->assertLessThan(strpos($html, 'Total Deduct'), strrpos(substr($html, 0, strpos($html, 'Total Deduct')), e(SalaryHead::where('code', 'tds')->value('name'))), 'After the heads');
        // Worked out from today's structure as you type, with the employee's PF / ESIC rule; never typed.
        $this->assertStringContainsString('data-qs-pf title=', $html);
        $this->assertStringContainsString('&quot;rate&quot;:0.12', str_replace('"', '&quot;', $html));
        $this->assertStringContainsString('data-qs-cut', $html);
        $this->assertStringContainsString('data-qs-net', $html);
        $this->assertStringContainsString('in hand', $html);
    }

    public function test_changed_cells_are_saved_from_one_date_for_many_employees(): void
    {
        $one = $this->employee('QS1', 20000);
        $two = $this->employee('QS2', 30000);
        $new = $this->employee('QS3');
        $basic = $this->head('basic');
        $hra = $this->head('hra');

        $this->save([
            $one->id => [$hra => ['value' => '5000', 'type' => 'amount']],
            $two->id => [$basic => ['value' => '32000', 'type' => 'amount'], $hra => ['value' => '', 'type' => 'amount']],
            $new->id => [$basic => ['value' => '15000', 'type' => 'amount'], $hra => ['value' => '40', 'type' => 'percent']],
        ])->assertOk()->assertJsonPath('message', __('messages.salary_master.quick_saved', ['count' => 3]));

        $sep = Carbon::parse('2025-09-15');
        $this->assertSame(25000.0, SalaryStructure::at($one, $sep)->gross_monthly, 'Only HRA changed');
        $this->assertSame(1, EmployeeSalaryRate::where('employee_id', $one->id)->where('salary_head_id', $basic)->count(), 'Basic kept its single row');
        $this->assertSame(32000.0, SalaryStructure::at($two, $sep)->gross_monthly, 'HRA emptied = stopped');
        $this->assertSame(21000.0, SalaryStructure::at($new, $sep)->gross_monthly, 'First salary with HRA 40% of Basic');
        $this->assertSame(24000.0, SalaryStructure::at($one, Carbon::parse('2025-08-15'))->gross_monthly, 'August keeps the old salary');
    }

    public function test_wrong_rows_are_refused_with_the_employee_name(): void
    {
        $one = $this->employee('QS1', 20000);
        $new = $this->employee('QS3');
        $basic = $this->head('basic');

        $this->save([$new->id => [$this->head('hra') => ['value' => '1000', 'type' => 'amount']]])
            ->assertStatus(422)->assertSee(__('messages.salary_master.quick_basic_needed', ['name' => 'Quick QS3']));
        $this->save([$one->id => [$basic => ['value' => '25000', 'type' => 'amount']]], '2024-12-01')->assertStatus(422);
        $this->save([$one->id => [$basic => ['value' => '25000', 'type' => 'amount']]], '4444-01-01')->assertStatus(422)->assertJsonValidationErrors('effective_from');
        $this->assertSame(1, EmployeeSalaryRate::where('employee_id', $one->id)->where('salary_head_id', $basic)->count(), 'Nothing saved');
    }

    public function test_a_wrong_row_does_not_stop_the_right_ones_and_can_be_saved_again(): void
    {
        $one = $this->employee('QS1', 20000);
        $new = $this->employee('QS3');
        $basic = $this->head('basic');
        $hra = $this->head('hra');
        $before = EmployeeSalaryRate::where('employee_id', $one->id)->where('salary_head_id', $basic)->count();

        $this->save([
            $one->id => [$basic => ['value' => '25000', 'type' => 'amount']],
            $new->id => [$hra => ['value' => '1000', 'type' => 'amount']],
        ], '2025-10-01')->assertStatus(422)->assertSee('Quick QS3');
        $this->assertSame($before + 1, EmployeeSalaryRate::where('employee_id', $one->id)->where('salary_head_id', $basic)->count(), 'The right row is saved');
        $this->assertSame(0, EmployeeSalaryRate::where('employee_id', $new->id)->count());

        // Fixed and saved again: goes through, the row saved before is not doubled.
        $this->save([
            $one->id => [$basic => ['value' => '25000', 'type' => 'amount']],
            $new->id => [$basic => ['value' => '15000', 'type' => 'amount']],
        ], '2025-10-01')->assertOk();
        $this->assertSame($before + 1, EmployeeSalaryRate::where('employee_id', $one->id)->where('salary_head_id', $basic)->count());
        $this->assertSame(1, EmployeeSalaryRate::where('employee_id', $new->id)->where('salary_head_id', $basic)->count());
    }

    public function test_a_row_date_wins_over_the_date_above(): void
    {
        $one = $this->employee('QS1', 20000);
        $two = $this->employee('QS2', 30000);
        $hra = $this->head('hra');

        $this->save([
            $one->id => ['from' => '2025-07-01', 'cells' => [$hra => ['value' => '5000', 'type' => 'amount']]],
            $two->id => [$hra => ['value' => '6000', 'type' => 'amount']],
        ], '2025-10-01')->assertOk();

        $this->assertSame(25000.0, SalaryStructure::at($one, Carbon::parse('2025-07-15'))->gross_monthly, 'Row date: from July');
        $this->assertSame(34000.0, SalaryStructure::at($two, Carbon::parse('2025-09-15'))->gross_monthly, 'No row date: still old in September');
        $this->assertSame(36000.0, SalaryStructure::at($two, Carbon::parse('2025-10-15'))->gross_monthly, 'Date above: from October');

        // No row date and no date above: refused with the name.
        $this->save([$two->id => [$hra => ['value' => '7000', 'type' => 'amount']]], '')
            ->assertStatus(422)->assertSee(__('messages.salary_master.quick_date_needed', ['name' => 'Quick QS2']));
        // A row with its own date needs nothing above.
        $this->save([$two->id => ['from' => '2025-11-01', 'cells' => [$hra => ['value' => '7000', 'type' => 'amount']]]], '')->assertOk();
    }
}
