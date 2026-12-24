<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ServerTableTest extends TestCase
{
    use DatabaseTransactions;

    private const TABLES = ['employees', 'departments', 'designations', 'holidays', 'leave_requests', 'leave_types',
        'payroll_runs', 'payroll_components', 'statutory_payroll_rules', 'rbac_users', 'users'];

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    private function rows(string $table, array $query = []): array
    {
        return $this->getJson(route('tables.rows', $table) . '?' . http_build_query($query), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
    }

    private function codes(string $html): array
    {
        preg_match_all('/(SRVT\d{2})/', $html, $matches);

        return array_values(array_unique($matches[1]));
    }

    public function test_every_list_page_and_endpoint_works(): void
    {
        $this->actingAs($this->admin());
        foreach (self::TABLES as $table) {
            $this->rows($table);
            $this->get(route('tables.export', $table))->assertOk();
        }
        foreach (['employees.index', 'departments.index', 'designations.index', 'holidays.index', 'leaves.applied',
            'payroll.index', 'payroll-components.index', 'payroll-rules.index', 'rbac.index', 'users.index'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('data-server-table', false);
        }
    }

    public function test_paging_search_filter_and_sort_happen_in_the_database(): void
    {
        $this->actingAs($this->admin());
        $companyId = optional(Employee::first())->company_id;
        $department = Department::create(['company_id' => $companyId, 'code' => 'SRVD', 'name' => 'Server Dept', 'status' => 1]);
        for ($i = 1; $i <= 23; $i++) {
            Employee::create([
                'company_id' => $companyId, 'employee_code' => sprintf('SRVT%02d', $i), 'name' => sprintf('Server Person %02d', $i),
                'joining_date' => '2025-01-01', 'department_id' => $i <= 5 ? $department->id : null,
                'status' => $i === 23 ? PayrollConstants::EMPLOYEE_SEPARATED : PayrollConstants::EMPLOYEE_ACTIVE,
            ]);
        }

        $page1 = $this->rows('employees', ['search' => 'Server Person', 'sort' => 'name', 'dir' => 'asc', 'per_page' => 10]);
        $page3 = $this->rows('employees', ['search' => 'Server Person', 'sort' => 'name', 'dir' => 'asc', 'per_page' => 10, 'page' => 3]);
        $this->assertSame(23, $page1['total']);
        $this->assertCount(10, $this->codes($page1['html']));
        $this->assertSame('SRVT01', $this->codes($page1['html'])[0]);
        $this->assertSame(['SRVT21', 'SRVT22', 'SRVT23'], $this->codes($page3['html']));

        $desc = $this->rows('employees', ['search' => 'Server Person', 'sort' => 'name', 'dir' => 'desc']);
        $this->assertSame('SRVT23', $this->codes($desc['html'])[0]);

        $this->assertSame(5, $this->rows('employees', ['search' => 'Server Person', 'f_department' => $department->id])['total']);
        $this->assertSame(1, $this->rows('employees', ['search' => 'Server Person', 'f_status' => PayrollConstants::EMPLOYEE_SEPARATED])['total']);
        $this->assertSame(5, $this->rows('employees', ['search' => 'Server Dept'])['total'], 'Search also looks at the department name');

        // A page past the end shows the last page instead of an empty table.
        $this->assertSame(['SRVT21', 'SRVT22', 'SRVT23'], $this->codes($this->rows('employees', ['search' => 'Server Person', 'sort' => 'name', 'page' => 99])['html']));

        // CSV contains every match, not just one page.
        $csv = $this->downloaded($this->get(route('tables.export', 'employees') . '?search=Server+Person'));
        $this->assertSame(24, substr_count($csv, "\n"), 'Header + 23 employees');
    }

    public function test_bad_input_is_ignored_and_permissions_are_checked(): void
    {
        $this->actingAs($this->admin());
        $this->rows('employees', ['sort' => 'name; drop table users', 'dir' => 'sideways', 'per_page' => 100000, 'f_status' => 'x', 'page' => -5]);
        $this->getJson(route('tables.rows', 'not_a_table'))->assertNotFound();

        $employeeUser = User::whereDoesntHave('roles', function ($roles) {
            $roles->where('code', 'super_admin');
        })->get()->first(function (User $user) {
            return ! $user->canAccess('rbac.view');
        });
        if ($employeeUser) {
            $this->actingAs($employeeUser)->getJson(route('tables.rows', 'rbac_users'))->assertForbidden();
        }
    }
}
