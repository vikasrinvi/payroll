<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Lists follow the Sr. No. (employees without one last, by code), not the name or code. */
class SerialOrderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reports_and_pickers_follow_serial_number(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $company = optional(Employee::first())->company_id;
        $make = function (string $code, string $name, ?int $serial) use ($company) {
            return Employee::create(['company_id' => $company, 'employee_code' => $code, 'name' => $name, 'serial_no' => $serial,
                'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        };
        $max = (int) Employee::max('serial_no');
        $make('ZZ9101', 'Aaron Serial', $max + 2);
        $make('ZZ9102', 'Zed Serial', $max + 1);
        $make('ZZ9100', 'Mid Serial', null);

        $engine = app(\App\Reports\ReportEngine::class);
        $result = $engine->run($engine->normalize(['dataset' => 'employee_overview', 'per_page' => 500]));
        $codes = collect($result['lines'])->pluck('values.employee_code')->filter(function ($code) {
            return strpos((string) $code, 'ZZ910') === 0;
        })->values()->all();
        $this->assertSame(['ZZ9102', 'ZZ9101', 'ZZ9100'], $codes);

        $reportsTo = array_values(array_filter(array_keys(app(\App\Repositories\EmployeeRepository::class)->reportingToOptions()), function ($id) {
            return in_array(Employee::find($id)->employee_code, ['ZZ9100', 'ZZ9101', 'ZZ9102'], true);
        }));
        $this->assertSame(['ZZ9102', 'ZZ9101', 'ZZ9100'], array_map(function ($id) { return Employee::find($id)->employee_code; }, $reportsTo));
        $this->assertSame(['serial', 'asc'], app(\App\Tables\TableRegistry::class)->make(\App\Tables\PayslipsTable::KEY)->defaultSort());
    }
}
