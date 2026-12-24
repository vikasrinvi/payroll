<?php

namespace App\View\Composers;

use App\Support\CategoryAccess;
use App\Support\CategoryFilter;
use Illuminate\View\View;

/**
 * Employee Category filter values for the views that show one, worked out here so the views only render them:
 * - categoryLock: the category a category user is fixed on (null for an Internal user);
 * - categoryFilterOptions: id => name of the categories the filter offers;
 * - categoryFilterDefault: the category a list opens with (null = all), and categoryFilterDefaults as a list.
 * A value the controller already passed is kept.
 */
class CategoryFilterComposer
{
    public function compose(View $view): void
    {
        $default = CategoryFilter::defaultKey();
        $values = [
            'categoryLock' => CategoryAccess::limit(),
            'categoryFilterOptions' => CategoryFilter::options(),
            'categoryFilterDefault' => $default,
            'categoryFilterDefaults' => $default === null ? [] : [$default],
        ];
        foreach ($values as $name => $value) {
            if (! array_key_exists($name, $view->getData())) {
                $view->with($name, $value);
            }
        }
    }
}
