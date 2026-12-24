<?php

namespace App\Http\Controllers;

/** Employee category master (OP, FS, MO…): picked on the employee. */
class EmployeeCategoryController extends LookupMasterController
{
    protected function model(): string { return \App\Models\EmployeeCategory::class; }

    protected function tableKey(): string { return 'employee_categories'; }

    protected function messageKey(): string { return 'employee_category'; }

    /** Leave Pay Rule, PF, ESIC: what salary does for everyone in the category. */
    protected function switches(): array { return array_keys(\App\Models\EmployeeCategory::SWITCHES); }
}
