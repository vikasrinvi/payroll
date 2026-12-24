<?php

namespace App\View\Composers;

use App\Support\ActiveMenu;
use App\Support\CategoryAccess;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * The page frame: the signed-in user, whether they are fixed on one Employee Category (body data-category-lock),
 * and the side menu with only the pages they may open (a section with none left is dropped) and the one entry
 * that lights up.
 */
class LayoutComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();
        $allowed = function (array $entry) use ($user) {
            return ! isset($entry['permission']) || ($user && $user->canAccess($entry['permission']));
        };
        $sections = config('payroll.nav_sections', []);
        $menu = [];
        foreach ($sections as $section) {
            $items = [];
            foreach ($section['items'] as $item) {
                if (! $allowed($item)) {
                    continue;
                }
                $item['children'] = array_values(array_filter($item['children'] ?? [], $allowed));
                $items[] = $item;
            }
            if ($items) {
                $section['items'] = $items;
                $menu[] = $section;
            }
        }

        $view->with([
            'categoryLock' => CategoryAccess::limit(),
            'menuSections' => $menu,
            'activeMenuRoute' => ActiveMenu::route($sections, Route::currentRouteName()),
        ]);
    }
}
