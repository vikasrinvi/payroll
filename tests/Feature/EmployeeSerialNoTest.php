<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Sr. No. is filled in by HR and sets the order of employee lists. */
class EmployeeSerialNoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    private function store(string $code, $serial)
    {
        return $this->post(route('employees.store'), [
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => $code, 'name' => 'Serial ' . $code, 'joining_date' => '2026-01-05',
            'employment_status' => 'active', 'employment_stage' => PayrollConstants::EMPLOYEE_ACTIVE, 'serial_no' => $serial,
        ]);
    }

    public function test_serial_is_saved_unique_and_orders_the_lists(): void
    {
        Employee::query()->update(['serial_no' => null]);
        $this->store('SRB', 2)->assertSessionHasNoErrors();
        $this->store('SRA', 1)->assertSessionHasNoErrors();
        $this->store('SRC', 2)->assertSessionHasErrors('serial_no');

        $this->assertSame(['SRA', 'SRB'], Employee::orderBySerial()->limit(2)->pluck('employee_code')->all());

        // Employees list: first column, default order.
        $response = $this->get(route('tables.rows', ['table' => 'employees']))->assertOk();
        $html = $response->json('html') ?? $response->getContent();
        $this->assertLessThan(strpos($html, 'Serial SRB'), strpos($html, 'Serial SRA'));

        // Attendance sheet follows the same order.
        $sheet = $this->get(route('attendance.index', ['month' => now()->format('Y-m')]))->assertOk()->getContent();
        $this->assertLessThan(strpos($sheet, 'Serial SRB'), strpos($sheet, 'Serial SRA'));
    }

    public function test_a_decimal_sequence_goes_in_between_and_the_list_still_counts_1_2_3(): void
    {
        Employee::query()->update(['serial_no' => null]);
        $this->store('SDA', 2)->assertSessionHasNoErrors();
        $this->store('SDC', 3)->assertSessionHasNoErrors();
        $this->store('SDB', '2.5')->assertSessionHasNoErrors();
        $this->store('SDD', 10)->assertSessionHasNoErrors();
        $this->store('SDX', '2.50')->assertSessionHasErrors('serial_no'); // same number as 2.5
        $this->store('SDY', '2.555')->assertSessionHasErrors('serial_no'); // only 2 decimals
        $this->store('SDZ', '0')->assertSessionHasErrors('serial_no');

        $this->assertSame(['SDA', 'SDB', 'SDC', 'SDD'], Employee::orderBySerial()->limit(4)->pluck('employee_code')->all());
        // Shown as typed: 2, 2.5, 3 (not 2.00).
        $this->assertSame([2, 2.5, 3, 10], Employee::orderBySerial()->limit(4)->pluck('serial_no')->all());
        $this->assertSame(2.5, Employee::where('employee_code', 'SDB')->firstOrFail()->formRecord()['serial_no']);

        // Employees list: in that order, the Sr. No. column counts 1, 2, 3, 4.
        $response = $this->get(route('tables.rows', ['table' => 'employees']))->assertOk();
        $html = $response->json('html') ?? $response->getContent();
        $positions = array_map(function ($code) use ($html) {
            return strpos($html, 'Serial ' . $code);
        }, ['SDA', 'SDB', 'SDC', 'SDD']);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
        $this->assertMatchesRegularExpression('/<td class="fw-medium">2<\/td>\s*<td>(?:(?!<\/tr>).)*Serial SDB/s', $html);

        // PHP-sorted lists (salary register, paysheet) use the same order.
        $keys = Employee::whereIn('employee_code', ['SDA', 'SDB', 'SDC', 'SDD'])->get()->sortBy(function ($employee) {
            return Employee::serialSortKey($employee);
        })->pluck('employee_code')->values()->all();
        $this->assertSame(['SDA', 'SDB', 'SDC', 'SDD'], $keys);
    }

    public function test_reports_have_a_serial_column(): void
    {
        $columns = app(\App\Reports\ReportEngine::class)->dataset('employee_master')->columns();
        // The stored number can be picked as "Seq. No."; Sr. No. itself is the running count every report has.
        $this->assertArrayHasKey('serial_no', $columns);
        $this->assertSame('Seq. No.', $columns['serial_no']['label']);
        $this->assertFalse($columns['serial_no']['default']);
    }
}
