<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SalaryMasterTableTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    private function makeEmployees(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $employee = Employee::create([
                'company_id' => optional(Employee::first())->company_id,
                'employee_code' => sprintf('ZZPAGE%02d', $i),
                'name' => sprintf('Pager Person %02d', $i),
                'joining_date' => '2025-01-01',
                'status' => PayrollConstants::EMPLOYEE_ACTIVE,
            ]);

            if ($i % 2 === 0) {
                $this->addSalary([
                    'employee_id' => $employee->id,
                    'effective_from' => '2025-01-01',
                    'basic_monthly' => 10000 + $i, // gross = basic here
                    'pf_applicable' => false,
                    'esic_applicable' => false,
                    'income_tax_applicable' => false,
                    'status' => PayrollConstants::STATUS_ACTIVE,
                ]);
            }
        }
    }

    private function names(string $html): array
    {
        preg_match_all('/<span class="fw-medium">\s*(Pager Person \d+)\s*<\/span>/', $html, $matches);

        return $matches[1];
    }

    public function test_pages_search_filter_and_sort_run_in_the_database(): void
    {
        $this->makeEmployees(22);
        $this->actingAs($this->admin());
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $page1 = $this->getJson(route('salary-master.table', ['search' => 'Pager Person', 'per_page' => 10, 'sort' => 'name']), $ajax)->assertOk()->json('html');
        $page3 = $this->getJson(route('salary-master.table', ['search' => 'Pager Person', 'per_page' => 10, 'sort' => 'name', 'page' => 3]), $ajax)->assertOk()->json('html');

        $this->assertCount(10, $this->names($page1));
        $this->assertSame('Pager Person 01', $this->names($page1)[0]);
        $this->assertSame(['Pager Person 21', 'Pager Person 22'], $this->names($page3));
        $this->assertStringContainsString('of 22 employees', $page1);

        $missing = $this->getJson(route('salary-master.table', ['search' => 'Pager Person', 'salary' => 'missing', 'per_page' => 20]), $ajax)->json('html');
        $this->assertCount(11, $this->names($missing));
        $this->assertStringContainsString('is-disabled', $missing);

        $byGross = $this->getJson(route('salary-master.table', ['search' => 'Pager Person', 'sort' => 'gross', 'dir' => 'desc', 'per_page' => 10]), $ajax)->json('html');
        $this->assertSame('Pager Person 22', $this->names($byGross)[0]);

        // Unknown sort/per-page values fall back safely instead of erroring.
        $this->getJson(route('salary-master.table', ['sort' => 'password', 'dir' => 'sideways', 'per_page' => 9999]), $ajax)->assertOk();
    }

    public function test_saving_by_ajax_asks_the_page_to_refresh_only_the_table(): void
    {
        $this->makeEmployees(1);
        $this->actingAs($this->admin());
        $employee = Employee::where('employee_code', 'ZZPAGE01')->firstOrFail();

        $this->postJson(route('salary-master.store'), $this->salaryForm($employee, '2025-01-01', ['basic' => 10000]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('refresh', 'salary-master');

        $this->assertSame(1, $employee->salaryRates()->count());
    }

    public function test_repeated_search_is_served_from_cache_until_data_changes(): void
    {
        $this->makeEmployees(3);
        // Finish the "request" that created the data (runs its end-of-request cache bump).
        $this->app->terminate();
        $this->actingAs($this->admin());
        $url = route('salary-master.table', ['search' => 'Pager Person', 'sort' => 'name']);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $first = $this->getJson($url, $ajax)->json('html');

        \DB::enableQueryLog();
        \DB::flushQueryLog();
        $second = $this->getJson($url, $ajax)->json('html');
        $tableQueries = collect(\DB::getQueryLog())->filter(function ($query) {
            return strpos($query['query'], 'employee_salary_histories') !== false
                || strpos($query['query'], 'from `employees`') !== false;
        });
        \DB::disableQueryLog();

        $this->assertSame($first, $second);
        $this->assertCount(0, $tableQueries, 'Same search again must not query employees/salaries');

        // Renaming an employee must show up straight away (cache is invalidated).
        Employee::where('employee_code', 'ZZPAGE01')->update(['name' => 'Ignored by events']);
        Employee::where('employee_code', 'ZZPAGE01')->firstOrFail()->update(['name' => 'Pager Person Renamed']);
        $third = $this->getJson($url, $ajax)->json('html');
        $this->assertStringContainsString('Pager Person Renamed', $third);
    }

    public function test_latest_salary_endpoint_prefills_the_add_form(): void
    {
        $this->makeEmployees(2);
        $this->actingAs($this->admin());

        $withSalary = Employee::where('employee_code', 'ZZPAGE02')->firstOrFail();
        $this->getJson(route('salary-master.latest', $withSalary))
            ->assertOk()
            ->assertJsonPath('salary.gross_monthly', 10002);

        $withoutSalary = Employee::where('employee_code', 'ZZPAGE01')->firstOrFail();
        $this->getJson(route('salary-master.latest', $withoutSalary))
            ->assertOk()
            ->assertJsonPath('salary', null)
            ->assertJsonPath('employee.joining_date', '2025-01-01');
    }
}
