<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\SalaryHead;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Activity log: who changed what (before / after), payroll actions, reports and logins. */
class ActivityLogTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 8, 5, 10));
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

    private function employee(): Employee
    {
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => 'LOG01',
            'name' => 'Log Person',
            'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000,
            'basic_monthly' => 15500, 'other_monthly' => 15500, 'pf_applicable' => false,
            'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE,
        ]);
        // Setup happened outside a request: write its entries now, as a finished request would.
        app(\App\Support\ActivityLogger::class)->flush();

        return $employee;
    }

    private function latest(string $module, string $action): ActivityLog
    {
        return ActivityLog::where('module', $module)->where('action', $action)->latest('id')->firstOrFail();
    }

    public function test_record_change_keeps_who_and_before_after(): void
    {
        $employee = $this->employee();
        $department = Department::create(['company_id' => $employee->company_id, 'code' => 'LOGD', 'name' => 'Log Dept', 'status' => 1]);
        app(\App\Support\ActivityLogger::class)->flush();

        $this->put(route('employees.update', $employee), [
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'LOG01', 'name' => 'Log Person Renamed', 'joining_date' => '2025-01-01',
            'department_id' => $department->id, 'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ])->assertSessionHasNoErrors();

        $log = $this->latest('employees', 'updated');
        $this->assertSame($this->admin()->id, $log->user_id);
        $this->assertSame(['Log Person', 'Log Person Renamed'], $log->changes['Name']);
        $this->assertSame([__('activity.blank'), 'Log Dept'], $log->changes['Department']);
        $this->assertStringContainsString('LOG01 - Log Person Renamed', $log->subject_label);
    }

    public function test_salary_heads_and_quick_attendance_are_logged_as_one_entry_each(): void
    {
        $employee = $this->employee();
        $hra = SalaryHead::where('code', 'hra')->firstOrFail();
        $this->post(route('salary-master.store'), $this->salaryForm($employee, '2025-06-01', ['basic' => 20000, 'hra' => 8000]))->assertSessionHasNoErrors();
        // Every head changed by one save is one entry: the new HRA and Basic's new amount together.
        $salaryLog = ActivityLog::where('module', 'salary_master')->latest('id')->firstOrFail();
        $this->assertSame('8,000.00', $salaryLog->changes[$hra->name][1]);
        $this->assertSame('20,000.00', $salaryLog->changes['Basic'][1]);

        $before = ActivityLog::where('module', 'attendance')->count();
        $this->postJson(route('attendance.quick.save'), [
            'month' => '2025-07',
            'rows_json' => json_encode([$employee->id => ['present' => 20, 'absent' => 2, 'leave' => []]]),
        ], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->assertSame($before + 1, ActivityLog::where('module', 'attendance')->count(), 'A whole month of days is one entry');
        $log = $this->latest('attendance', 'updated');
        // Absent 2; every other working day of the month becomes present by itself.
        $working = count(app(\App\Repositories\QuickAttendanceRepository::class)->sheet('2025-07')['rows']->first(function ($row) use ($employee) {
            return $row['employee']->id === $employee->id;
        })['days']['working_dates']);
        $this->assertCount($working, $log->changes);
        $this->assertContains([__('activity.not_marked'), 'Absent'], array_values($log->changes));
    }

    public function test_payroll_reports_and_logins_are_logged(): void
    {
        $employee = $this->employee();
        $this->markAttendance('2025-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2025-07'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Jul 2025', $this->latest('payroll', 'generated')->subject_label);

        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();
        $transfer = $this->latest('payroll', 'transferred');
        $this->assertSame($row->id, (int) $transfer->subject_id);
        $statusLog = ActivityLog::where('module', 'payroll')->where('action', 'updated')->where('subject_id', $row->id)->latest('id')->firstOrFail();
        $this->assertSame(PayrollConstants::payrollStatusLabel(PayrollConstants::PAYROLL_PAID), $statusLog->changes['Status'][1]);

        $params = ['dataset' => 'salary_register', 'month_from' => '2025-07', 'month_to' => '2025-07'];
        $this->getJson(route('payroll-reports.preview', $params), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->getJson(route('payroll-reports.preview', $params + ['search' => 'Log']), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame(1, ActivityLog::where('action', 'report_run')->count(), 'Re-running a report updates the same entry');
        $this->get(route('payroll-reports.export', $params + ['format' => 'csv']))->assertOk();
        $this->assertStringContainsString('(CSV)', $this->latest('reports', 'report_export')->subject_label);

        $this->post(route('logout'));
        $this->assertSame($this->admin()->id, $this->latest('login', 'logout')->user_id);
        $this->post(route('login.store'), ['email' => config('payroll_permissions.admin_user.email'), 'password' => 'wrong-password']);
        $this->assertSame(config('payroll_permissions.admin_user.email'), $this->latest('login', 'login_failed')->subject_label);
    }

    public function test_page_shows_tabs_and_filters(): void
    {
        $this->employee();
        $this->put(route('employees.update', Employee::where('employee_code', 'LOG01')->first()), [
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'LOG01', 'name' => 'Tab Person', 'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);

        $this->get(route('activity-log.index'))->assertOk()->assertSee(__('activity.modules.employees'))->assertSee('Tab Person');
        $this->get(route('activity-log.index', ['module' => 'reports', 'search' => 'Tab Person']))->assertOk()->assertDontSee('Tab Person</strong> (LOG01)', false);
        $this->get(route('activity-log.index', ['module' => 'employees', 'search' => 'Tab Person']))->assertOk()->assertSee('Tab Person</strong> (LOG01)', false);

        // Clicking a tab only reloads the table and the counts.
        $json = $this->getJson(route('activity-log.index', ['module' => 'employees', 'partial' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json();
        $this->assertStringContainsString('Tab Person</strong> (LOG01)', $json['html']);
        $this->assertStringNotContainsString('data-log-tab', $json['html']);
        $this->assertGreaterThan(0, $json['counts']['employees']);
        $this->assertTrue($json['has_filters'], 'A chosen tab can be cleared');
        $this->assertFalse($this->getJson(route('activity-log.index', ['partial' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])->json('has_filters'));
    }
}
