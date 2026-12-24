<?php

namespace App\Tables;

use App\Models\Department;
use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;

class DepartmentsTable extends StatusMasterTable
{
    use Concerns\CompanyWideMasterTable;
    use Concerns\LinksRowsToEmployees;

    protected function employeeFilterFor($row): array { return ['department', $row->id]; }

    public function key(): string { return 'departments'; }

    public function permission(): string { return 'organization.view'; }

    protected function query(): Builder { return Department::query()->withCount('employees'); }

    public function rowsView(): string { return 'organization.partials.department-rows'; }

    protected function sorts(): array
    {
        return ['name' => 'name', 'code' => 'code', 'employees' => 'employees_count', 'status' => 'status'];
    }

    protected function searchColumns(): array { return ['code', 'name']; }

    public function csvColumns(): array
    {
        return [
            'Code' => function ($d) { return $d->code; },
            'Department' => function ($d) { return $d->name; },
            'Employees' => function ($d) { return $d->employees_count; },
            'Status' => function ($d) { return PayrollConstants::statusLabel($d->status); },
        ];
    }
}
