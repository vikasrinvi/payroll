<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Salary Register: Generate and Recalculate for one employee, besides the whole month. */
class GenerateOneEmployeeTest extends TestCase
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

    private function employee(string $code): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => "One $code",
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000, 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        return $employee;
    }

    private function rows(Employee $employee)
    {
        return PayrollEmployee::where('employee_id', $employee->id)->whereHas('run.period', function ($query) {
            $query->where('period_key', '2025-07');
        });
    }

    public function test_generate_makes_only_that_employees_salary(): void
    {
        $one = $this->employee('ONE1');
        $other = $this->employee('ONE2');
        $this->get(route('payroll.index', ['month' => '2025-07', 'search' => 'ONE1']))->assertOk()->assertSee(route('payroll.employees.generate', $one), false);

        $this->markAttendance('2025-07');
        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-07'], self::AJAX)->assertOk()->assertJsonPath('message', 'Salary of One ONE1 generated: net 31,000.00.');
        $this->assertSame(1, $this->rows($one)->count());
        $this->assertSame(0, $this->rows($other)->count(), 'Others are left for later');

        // Again: recalculated, not doubled.
        $this->markAttendance('2025-07');
        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $this->assertSame(1, $this->rows($one)->count());

        // Recalculate of the one row after a change.
        AttendanceEntry::withoutEvents(function () use ($one) {
            AttendanceEntry::updateOrCreate(['employee_id' => $one->id, 'attendance_date' => '2025-07-02'], ['status' => PayrollConstants::ATTENDANCE_ABSENT]);
        });
        $row = $this->rows($one)->firstOrFail();
        $this->putJson(route('payroll.employees.recalculate', $row), [], self::AJAX)->assertOk();
        $this->assertEquals(30000.0, (float) $row->fresh()->net_pay);
    }

    public function test_generate_follows_the_month_rules(): void
    {
        $one = $this->employee('ONE3');
        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-08'], self::AJAX)->assertStatus(422)->assertJsonValidationErrors('period_month');
        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2024-12'], self::AJAX)->assertStatus(422)->assertJsonValidationErrors('salary');

        $this->markAttendance('2025-07');
        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $this->put(route('payroll.employees.settle', $this->rows($one)->firstOrFail()))->assertSessionHasNoErrors();
        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-07'], self::AJAX)->assertStatus(422)->assertJsonValidationErrors('salary');
    }

    public function test_paysheet_shows_days_by_leave_type_and_totals(): void
    {
        $one = $this->employee('ONE5');
        AttendanceEntry::create(['employee_id' => $one->id, 'attendance_date' => '2025-07-08', 'status' => PayrollConstants::ATTENDANCE_LEAVE,
            'leave_type_id' => \App\Models\LeaveType::where('code', 'CL')->value('id'), 'leave_day_part' => 'full']);
        AttendanceEntry::create(['employee_id' => $one->id, 'attendance_date' => '2025-07-09', 'status' => PayrollConstants::ATTENDANCE_ABSENT]);
        $this->markAttendance('2025-07');
        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $row = $this->rows($one)->firstOrFail();

        $html = $this->get(route('payroll.runs.show', $row->run), self::AJAX)->assertOk()->getContent();
        $this->assertStringContainsString('EMPLOYEE PAYSHEET FOR THE MONTH JULY 2025', $html);
        // One cell holds several values one under the other, like the old paysheet.
        $cell = function (string $key, string $part = 'tbody') use ($html) {
            preg_match('/<' . $part . '[ >].*?<t[dh] data-col="' . $key . '"[^>]*>(.*?)<\/t[dh]>/s', $html, $m);
            preg_match_all('/<div data-line="\d+"(?: class="paysheet-mark")?>(.*?)<\/div>/s', $m[1] ?? '', $lines);

            return array_map(function ($line) { return trim(strip_tags(html_entity_decode($line))); }, $lines[1]);
        };
        $codes = \App\Models\LeaveType::where('status', 1)->orderBy('id')->pluck('code')->all();
        $this->assertSame(array_merge(['Pres'], $codes, ['Abs', 'P Days']), $cell('days', 'thead'));
        // 30 paid days of 31: 29 present + 1 CL, 1 absent.
        $days = array_combine(array_merge(['Pres'], $codes, ['Abs', 'P Days']), $cell('days'));
        $this->assertSame('29.0', $days['Pres']);
        $this->assertSame('1.0', $days['CL']);
        $this->assertSame('0.0', $days['EL']);
        $this->assertSame('1.0', $days['Abs']);
        $this->assertSame('30.0', $days['P Days']);
        $this->assertSame(['GROSS', '(A)'], $cell('gross', 'thead'));
        $this->assertSame(['Total', 'Deduct.', '(B)'], $cell('total', 'thead'));
        $this->assertSame(['Net', 'Payable', '(A-B)'], $cell('net', 'thead'));
        $this->assertSame([\App\Support\Money::format($row->fresh()->net_pay)], $cell('net'));
        // PF in its own column with the wage it was cut on; then Income Tax / ESIC.
        $this->assertSame(['PF Wages'], $cell('pf_wage', 'thead'));
        $this->assertSame(['PF'], $cell('pf', 'thead'));
        $this->assertSame(['Income Tax', 'ESIC'], $cell('statutory', 'thead'));
        $pfLine = $row->fresh()->items->first(function ($item) {
            return ($item->meta['formula'] ?? '') === 'employee_pf_amount';
        });
        if ($pfLine && (float) $pfLine->amount > 0) {
            $this->assertSame([\App\Support\Money::format($pfLine->meta['pf_wage'])], $cell('pf_wage'));
            $this->assertSame([\App\Support\Money::format($pfLine->amount)], $cell('pf'));
        }
        // Paysheet columns shown, add-ons hidden until ticked.
        $this->assertMatchesRegularExpression('/<th data-col="days" rowspan="2" class="paysheet-stack text-end ">/', $html);
        $this->assertMatchesRegularExpression('/<th data-col="bank" rowspan="2" class="paysheet-stack  d-none">/', $html);
    }

    public function test_payroll_run_can_be_viewed(): void
    {
        $one = $this->employee('ONE4');
        $this->markAttendance('2025-07');
        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $run = $this->rows($one)->firstOrFail()->run;

        $this->get(route('payroll.runs.show', $run), self::AJAX)->assertOk()->assertSee('July 2025')->assertSee('ONE ONE4')->assertDontSee('Open Salary Register');
        $html = $this->getJson(route('tables.rows', 'payroll_runs'), self::AJAX)->assertOk()->json('html');
        $this->assertStringContainsString('href="' . route('payroll.runs.show', $run) . '" data-view-modal', $html);
    }

    public function test_paysheet_downloads_as_csv_with_the_chosen_columns(): void
    {
        $one = $this->employee('ONE6');
        $this->markAttendance('2025-07');
        $this->postJson(route('payroll.employees.generate', $one), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $run = $this->rows($one)->firstOrFail()->run;

        $csv = $this->downloaded($this->get(route('payroll.runs.download', [$run, 'format' => 'csv', 'cols' => 'sl,employee,days,net,sign,bogus']))
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8'));
        $lines = array_map('str_getcsv', preg_split('/\r?\n/', trim(substr($csv, 3))));
        // Data only: no title rows (a CSV cannot merge or centre them; the Excel downloads have them).
        // One column per heading; Remark is left out of the CSV.
        $codes = \App\Models\LeaveType::where('status', 1)->orderBy('id')->pluck('code')->all();
        $header = array_merge(['SL No.', 'UAN', 'ESIC No.', 'Emp. PF No.', 'Emp Name', 'Designation', 'Department', 'Pres'], $codes, ['Abs', 'P Days', 'Net Payable (A-B)']);
        $this->assertSame($header, $lines[0]);
        $mine = collect($lines)->first(function ($line) { return ($line[4] ?? '') === 'ONE ONE6 (ONE6)'; });
        $this->assertSame('31000.00', end($mine));
        $this->assertStringStartsWith('TOTAL (', collect($lines)->last()[1]);
    }
}
