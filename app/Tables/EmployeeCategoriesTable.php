<?php

namespace App\Tables;

class EmployeeCategoriesTable extends LookupMasterTable
{
    public function key(): string { return 'employee_categories'; }

    protected function model(): string { return \App\Models\EmployeeCategory::class; }

    /** The list's columns plus each salary switch (Yes / No). */
    public function csvColumns(): array
    {
        $columns = parent::csvColumns();
        foreach (\App\Models\EmployeeCategory::SWITCHES as $switch => $label) {
            $columns[$label] = function ($row) use ($switch) { return $row->{$switch} === false ? 'No' : 'Yes'; };
        }

        return $columns;
    }
}
