<?php

namespace App\Models\Scopes;

use App\Support\CategoryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Employees of the signed-in user's category only (see CategoryAccess); Internal users see all. */
class EmployeeCategoryScope implements Scope
{
    public function apply(Builder $builder, Model $model)
    {
        CategoryAccess::applyToEmployees($builder->getQuery(), $model->getTable());
    }
}
