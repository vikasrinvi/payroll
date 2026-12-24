<?php

namespace App\Tables;

use App\Models\Designation;
use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;

class DesignationsTable extends StatusMasterTable
{
    use Concerns\CompanyWideMasterTable;
    use Concerns\LinksRowsToEmployees;

    protected function employeeFilterFor($row): array { return ['designation', $row->title]; }

    public function key(): string { return 'designations'; }

    public function permission(): string { return 'organization.view'; }

    /** With how many employees have it (employees keep the designation's title). */
    protected function query(): Builder
    {
        return Designation::query()->select('designations.*')->selectSub(
            \App\Models\Employee::query()->selectRaw('COUNT(*)')->whereColumn('employees.designation', 'designations.title'),
            'employees_count'
        );
    }

    public function rowsView(): string { return 'organization.partials.designation-rows'; }

    protected function sorts(): array
    {
        return ['title' => 'title', 'code' => 'code', 'employees' => 'employees_count', 'status' => 'status'];
    }

    protected function searchColumns(): array { return ['code', 'title']; }

    public function csvColumns(): array
    {
        return [
            'Code' => function ($d) { return $d->code; },
            'Designation' => function ($d) { return $d->title; },
            'Employees' => function ($d) { return (int) $d->employees_count; },
            'Status' => function ($d) { return PayrollConstants::statusLabel($d->status); },
        ];
    }
}
