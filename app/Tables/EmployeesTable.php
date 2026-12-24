<?php

namespace App\Tables;

use App\Models\Department;
use App\Models\Employee;
use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;

class EmployeesTable extends ServerTable
{
    public function key(): string
    {
        return 'employees';
    }

    public function permission(): string
    {
        return 'employees.view';
    }

    protected function query(): Builder
    {
        return Employee::query()
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->select('employees.*')
            ->with(['department', 'category', 'user.roles']);
    }

    protected function joinedTables(): array
    {
        return ['employees', 'departments'];
    }

    public function rowsView(): string
    {
        return 'employees.partials.rows';
    }

    protected function sorts(): array
    {
        return [
            'serial_no' => 'employees.serial_no', // first = default order
            'name' => 'employees.name',
            'email' => 'employees.email',
            'joining_date' => 'employees.joining_date',
            'department' => 'departments.name',
            'status' => 'employees.status',
        ];
    }

    protected function searchColumns(): array
    {
        return ['employees.serial_no', 'employees.name', 'employees.employee_code', 'employees.email', 'employees.designation',
            'employees.uan_number', 'employees.pf_member_id', 'departments.name'];
    }

    public function filters(): array
    {
        return [
            'department' => ['label' => 'Department', 'options' => Department::orderBy('name')->pluck('name', 'id')->all()],
            'status' => ['label' => 'Status', 'options' => PayrollConstants::employeeStatusOptions()],
            // The master's categories, and employees with none / a removed one (as on Quick Salary / Employee).
            'category' => ['label' => 'Category', 'options' => \App\Support\CategoryFilter::options(), 'default' => \App\Support\CategoryFilter::defaultKeys()],
            'grade' => ['label' => 'Grade', 'options' => \App\Models\Grade::forSelect()],
            // Employees keep the designation's title, so the title is the value.
            'designation' => ['label' => 'Designation', 'options' => \App\Models\Designation::orderBy('title')->pluck('title', 'title')->all()],
        ];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        if ($name === 'department') {
            $query->whereIn('employees.department_id', array_map('intval', $values));
        } elseif ($name === 'status') {
            $query->whereIn('employees.status', array_map('intval', $values));
        } elseif ($name === 'category') {
            \App\Support\CategoryFilter::apply($query, $values);
        } elseif ($name === 'grade') {
            $query->whereIn('employees.grade_id', array_map('intval', $values));
        } elseif ($name === 'designation') {
            $query->whereIn('employees.designation', $values);
        }
    }

    public function csvColumns(): array
    {
        return [
            // Sr. No. counts 1, 2, 3… in the list's order (sequence number first), not the stored number.
            'Sr. No.' => function ($e, $line = null) { return $line; },
            'Emp. Code' => function ($e) { return $e->employee_code; },
            'Name' => function ($e) { return $e->name; },
            'Email' => function ($e) { return $e->email; },
            'Department' => function ($e) { return optional($e->department)->name; },
            'Designation' => function ($e) { return $e->designation; },
            'Joining Date' => function ($e) { return optional($e->joining_date)->format('d-m-Y'); },
            'UAN' => function ($e) { return $e->uan_number; },
            'PF Member ID' => function ($e) { return $e->pf_member_id; },
            'Status' => function ($e) { return PayrollConstants::employeeStatusLabel($e->status); },
        ];
    }
}
