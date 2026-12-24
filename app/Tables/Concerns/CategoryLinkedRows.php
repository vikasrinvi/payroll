<?php

namespace App\Tables\Concerns;

use App\Models\EmployeeCategory;
use App\Support\CategoryAccess;
use Illuminate\Support\Collection;

/**
 * List of a master that can be for some Employee Categories (App\Models\Concerns\HasEmployeeCategories):
 * per row its categories, their names ("All categories" when none) and whether the signed-in user may change
 * it (a category user only one that is exactly their own category's).
 */
trait CategoryLinkedRows
{
    public function viewData(Collection $rows): array
    {
        $limit = CategoryAccess::limit();
        $names = EmployeeCategory::withTrashed()->pluck('name', 'id');
        $info = [];
        foreach ($rows as $row) {
            $ids = $row->categoryIds();
            $info[$row->getKey()] = [
                'categories' => $ids,
                'label' => $ids ? collect($ids)->map(function ($id) use ($names) {
                    return $names[$id] ?? 'Category';
                })->sort()->implode(', ') : 'All categories',
                'can_change' => $limit === null || $ids === [$limit],
            ];
        }

        return array_merge(parent::viewData($rows), ['categoryInfo' => $info]);
    }
}
