<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\Role;
use App\Support\CategoryFilter;
use App\Support\EmployeePicker;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Every employee drop-down comes with an Employee Category drop-down that opens on the default category. */
class EmployeePickerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_employee_lists_carry_their_categories_and_the_default(): void
    {
        $this->actingAs(Role::where('code', 'super_admin')->firstOrFail()->users()->firstOrFail());
        $office = EmployeeCategory::firstOrCreate(['name' => 'Office Staff'], ['status' => 1]);
        config(['payroll.defaults.employee_category' => 'Office Staff']);
        $employee = Employee::firstOrFail();
        $employee->forceFill(['employee_category_id' => $office->id])->saveQuietly();
        $other = Employee::where('id', '!=', $employee->id)->firstOrFail();
        $other->forceFill(['employee_category_id' => null])->saveQuietly();

        $map = EmployeePicker::categoryMap();
        $this->assertSame((string) $office->id, $map[$employee->id]);
        $this->assertSame(CategoryFilter::NONE, $map[$other->id], 'No category: the "No category" choice');

        foreach (['loans.index', 'salary-master.index', 'leaves.apply', 'holidays.index'] as $route) {
            $page = $this->get(route($route))->assertOk()->getContent();
            $this->assertStringContainsString('data-employee-select', $page, $route);
            $this->assertStringContainsString('data-category-default="' . $office->id . '"', $page, $route);
        }
        // Employee form: Reports To follows the employee's own Category (no drop-down of its own).
        $page = $this->get(route('employees.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-employee-select', $page);
        $this->assertStringContainsString('[name=&quot;employee_category_id&quot;]"', $page);
        // Reports: the employee list follows the page's own category filter.
        $this->assertStringContainsString('data-category-source="#reportCategories"', $this->get(route('payroll-reports.index'))->getContent());
    }
}
