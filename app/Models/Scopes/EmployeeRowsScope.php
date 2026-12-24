<?php

namespace App\Models\Scopes;

use App\Support\CategoryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Rows of an employee (salary, attendance, leave…) only for employees the signed-in user sees. */
class EmployeeRowsScope implements Scope
{
    public function apply(Builder $builder, Model $model)
    {
        CategoryAccess::applyToEmployeeIds($builder->getQuery(), $model->getTable() . '.employee_id');
    }
}
