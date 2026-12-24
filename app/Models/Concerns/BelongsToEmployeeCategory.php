<?php

namespace App\Models\Concerns;

use App\Models\Scopes\EmployeeRowsScope;
use App\Support\CategoryAccess;

/**
 * A row of one employee (employee_id): a category user reads and changes it only for an employee of
 * their own category (see CategoryAccess).
 */
trait BelongsToEmployeeCategory
{
    public static function bootBelongsToEmployeeCategory(): void
    {
        static::addGlobalScope(new EmployeeRowsScope());

        $guard = function ($model) {
            if (! CategoryAccess::limited()) {
                return;
            }
            foreach (array_unique(array_filter([$model->getOriginal('employee_id'), $model->employee_id])) as $employeeId) {
                if (! CategoryAccess::allowsEmployeeId($employeeId)) {
                    CategoryAccess::deny();
                }
            }
        };
        static::saving($guard);
        static::deleting($guard);
    }
}
