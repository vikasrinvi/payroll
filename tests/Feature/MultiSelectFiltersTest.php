<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Reports\ReportEngine;
use App\Repositories\SalaryMasterRepository;
use App\Support\PayrollConstants;
use App\Tables\TableRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Filters accept several picked options (none picked = all). */
class MultiSelectFiltersTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    private function people(): array
    {
        $companyId = optional(Employee::first())->company_id;
        $a = Department::create(['company_id' => $companyId, 'code' => 'MSA', 'name' => 'Multi A', 'status' => 1]);
        $b = Department::create(['company_id' => $companyId, 'code' => 'MSB', 'name' => 'Multi B', 'status' => 1]);
        $c = Department::create(['company_id' => $companyId, 'code' => 'MSC', 'name' => 'Multi C', 'status' => 1]);
        foreach ([['MS1', $a, PayrollConstants::EMPLOYEE_ACTIVE], ['MS2', $b, PayrollConstants::EMPLOYEE_SEPARATED], ['MS3', $c, PayrollConstants::EMPLOYEE_ACTIVE]] as [$code, $dept, $status]) {
            Employee::create([
                'company_id' => $companyId, 'department_id' => $dept->id, 'employee_code' => $code, 'name' => 'Multi ' . $code,
                'joining_date' => '2026-01-01', 'status' => $status,
            ]);
        }

        return [$a, $b, $c];
    }

    public function test_server_table_filter_with_several_options(): void
    {
        [$a, $b] = $this->people();
        $table = app(TableRegistry::class)->make('employees');

        $state = $table->state(['search' => 'Multi', 'f_department' => [(string) $a->id, (string) $b->id]]);
        $codes = $table->filteredQuery($state)->pluck('employee_code')->sort()->values()->all();
        $this->assertSame(['MS1', 'MS2'], $codes);

        // Unknown values are dropped; a single value (old links) still works.
        $this->assertSame([(string) $a->id], $table->state(['f_department' => [(string) $a->id, '999999']])['filters']['department']);
        $this->assertSame([(string) $a->id], $table->state(['f_department' => (string) $a->id])['filters']['department']);
        $this->assertStringContainsString(rawurlencode('f_department[]') . '=' . $a->id, $table->stateQuery($state));

        $this->getJson(route('tables.rows', ['table' => 'employees', 'search' => 'Multi', 'f_department' => [$a->id, $b->id]]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('Multi MS1')->assertSee('Multi MS2')->assertDontSee('Multi MS3');
    }

    public function test_salary_master_departments_and_statuses(): void
    {
        [$a, $b, $c] = $this->people();
        $repo = app(SalaryMasterRepository::class);
        $codes = function (array $input) use ($repo) {
            return collect($repo->tablePage($input + ['search' => 'Multi'])->items())->pluck('employee_code')->sort()->values()->all();
        };

        $this->assertSame(['MS1', 'MS3'], $codes([]), 'First visit: working employees');
        $this->assertSame(['MS1', 'MS2'], $codes(['department' => [$a->id, $b->id], 'status' => ['working', 'separated']]));
        $this->assertSame(['MS1', 'MS2', 'MS3'], $codes(['status' => ['']]), 'Nothing picked = everyone');
    }

    public function test_report_and_activity_log_filters_take_several_options(): void
    {
        $engine = app(ReportEngine::class);
        $params = $engine->normalize(['dataset' => 'leave_requests', 'leave_status' => ['1', '2'], 'pf' => ['yes', 'no'], 'tds' => ['yes'], 'employee_status' => ['working', 'separated']]);

        $this->assertSame([1, 2], $params['leave_status']);
        $this->assertSame('', $params['pf'], 'Yes and No together = any');
        $this->assertSame('yes', $params['tds']);
        $this->assertSame('all', $params['employee_status']);
        $engine->run($params);

        $this->getJson(route('activity-log.index', ['partial' => 1, 'action' => ['login', 'logout'], 'user' => [1, 2]]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('has_filters', true);
    }
}
