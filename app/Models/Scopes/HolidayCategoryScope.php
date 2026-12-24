<?php

namespace App\Models\Scopes;

use App\Support\CategoryAccess;
use App\Support\HolidayCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A category user sees the holidays for everyone (no row in holiday_categories), the ones for their own
 * category, and the ones that include their category among several; Internal users see all.
 */
class HolidayCategoryScope implements Scope
{
    public function apply(Builder $builder, Model $model)
    {
        $limit = CategoryAccess::limit();
        if ($limit === null || ! HolidayCalendar::hasCategory()) {
            return;
        }
        $builder->where(function ($where) use ($limit) {
            $where->whereDoesntHave('categories')->orWhereHas('categories', function ($category) use ($limit) {
                $category->where('employee_categories.id', $limit);
            });
        });
    }
}
