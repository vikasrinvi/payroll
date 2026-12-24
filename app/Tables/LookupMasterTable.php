<?php

namespace App\Tables;

use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;

/** Code + name masters (Grade, Employee Category) with how many employees use each. */
abstract class LookupMasterTable extends StatusMasterTable
{
    use Concerns\CompanyWideMasterTable;
    use Concerns\LinksRowsToEmployees;

    /** Grades filter the Employees list by grade, Employee Categories by category. */
    protected function employeeFilterFor($row): array { return [$this->key() === 'grades' ? 'grade' : 'category', $row->id]; }

    abstract protected function model(): string;

    public function permission(): string { return 'organization.view'; }

    protected function query(): Builder
    {
        $model = $this->model();

        return $model::query()->withCount('employees');
    }

    public function rowsView(): string { return 'organization.partials.lookup-rows'; }

    protected function sorts(): array
    {
        return ['name' => 'name', 'code' => 'code', 'employees' => 'employees_count', 'status' => 'status'];
    }

    protected function searchColumns(): array { return ['code', 'name']; }

    public function csvColumns(): array
    {
        return [
            'Code' => function ($row) { return $row->code; },
            'Name' => function ($row) { return $row->name; },
            'Employees' => function ($row) { return $row->employees_count; },
            'Status' => function ($row) { return PayrollConstants::statusLabel($row->status); },
        ];
    }
}
