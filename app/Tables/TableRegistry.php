<?php

namespace App\Tables;

/** Every server-side list, by the key used in URLs and config('payroll.tables'). */
class TableRegistry
{
    private const TABLES = [
        'employees' => EmployeesTable::class,
        'departments' => DepartmentsTable::class,
        'designations' => DesignationsTable::class,
        'grades' => GradesTable::class,
        'employee_categories' => EmployeeCategoriesTable::class,
        'holidays' => HolidaysTable::class,
        'leave_requests' => LeaveRequestsTable::class,
        'leave_types' => LeaveTypesTable::class,
        'payroll_runs' => PayrollRunsTable::class,
        PayslipsTable::KEY => PayslipsTable::class,
        'payroll_components' => PayrollComponentsTable::class,
        'salary_heads' => SalaryHeadsTable::class,
        'salary_treatments' => SalaryTreatmentsTable::class,
        'statutory_payroll_rules' => StatutoryRulesTable::class,
        'rbac_users' => RbacUsersTable::class,
        'users' => UsersTable::class,
    ];

    public function has(string $key): bool
    {
        return isset(self::TABLES[$key]);
    }

    public function make(string $key): ServerTable
    {
        abort_unless($this->has($key), 404);

        return app(self::TABLES[$key]);
    }

    /**
     * First render of a table inside its page. The table's state travels in the
     * page URL as ?<key>=<query string>, so a refresh shows the same page/search.
     *
     * @param  \Illuminate\Http\Request|null  $request
     */
    public function render(string $key, $request): array
    {
        parse_str((string) optional($request)->query($key, ''), $input);

        return $this->make($key)->render(is_array($input) ? $input : []);
    }
}
