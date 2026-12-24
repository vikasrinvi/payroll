<?php

namespace App\Models\Concerns;

use App\Models\EmployeeCategory;
use App\Support\CategoryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A master that is for every Employee Category (no link) or for some of them (salary heads, formula rules):
 * rows in category_links. Salary uses it only for the employees of those categories.
 * - A category user sees the ones for everyone and the ones that include their category;
 * - they add, change and remove only the ones that are exactly their own category's (a new one they add is
 *   their category's); the ones for everyone or several categories are changed by Internal users.
 */
trait HasEmployeeCategories
{
    /** @var array|null class => [id => sorted category ids], read once per request */
    private static $categoryLinkMap = [];

    public static function bootHasEmployeeCategories(): void
    {
        static::addGlobalScope('employee_category_links', function (Builder $query) {
            $limit = CategoryAccess::limit();
            if ($limit === null || ! self::categoryLinksReady()) {
                return;
            }
            $model = $query->getModel();
            $query->where(function ($where) use ($model, $limit) {
                $links = DB::table('category_links')->select('linkable_id')->where('linkable_type', get_class($model));
                $where->whereNotIn($model->getQualifiedKeyName(), $links)
                    ->orWhereIn($model->getQualifiedKeyName(), (clone $links)->where('employee_category_id', $limit));
            });
        });
        $guard = function ($model) {
            $limit = CategoryAccess::limit();
            if ($limit !== null && $model->exists && self::categoryLinksReady() && $model->categoryIds() !== [$limit]) {
                CategoryAccess::deny();
            }
        };
        static::updating($guard);
        static::deleting($guard);
        // What a category user adds is their own category's.
        static::created(function ($model) {
            $limit = CategoryAccess::limit();
            if ($limit && self::categoryLinksReady() && ! $model->categoryIds()) {
                $model->syncCategories([$limit]);
            }
        });
    }

    public static function categoryLinksReady(): bool
    {
        static $ready = null;
        if ($ready === null) {
            $ready = Schema::hasTable('category_links');
        }

        return $ready;
    }

    public function categories()
    {
        return $this->morphToMany(EmployeeCategory::class, 'linkable', 'category_links')->withTrashed();
    }

    /** Sorted category ids this is for ([] = every category). */
    public function categoryIds(): array
    {
        if (! self::categoryLinksReady() || ! $this->exists) {
            return [];
        }
        $key = static::class . '@' . (app()->bound('request') ? spl_object_id(app('request')) : 0);
        if (! isset(self::$categoryLinkMap[$key])) {
            self::$categoryLinkMap = [];
            $map = [];
            foreach (DB::table('category_links')->where('linkable_type', static::class)->orderBy('employee_category_id')->get() as $link) {
                $map[(int) $link->linkable_id][] = (int) $link->employee_category_id;
            }
            self::$categoryLinkMap[$key] = $map;
        }

        return self::$categoryLinkMap[$key][(int) $this->getKey()] ?? [];
    }

    /** Whether it is for an employee of this category (no category = only what is for everyone). */
    public function appliesToCategory($categoryId): bool
    {
        $ids = $this->categoryIds();

        return ! $ids || ($categoryId && in_array((int) $categoryId, $ids, true));
    }

    /**
     * Sets the categories ([] = everyone). A category user may only keep it to their own category; the change
     * shows as "Applies To" in the Activity Log.
     */
    public function syncCategories(array $categoryIds): void
    {
        if (! self::categoryLinksReady()) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $categoryIds))));
        sort($ids);
        $limit = CategoryAccess::limit();
        if ($limit !== null && $ids !== [$limit]) {
            CategoryAccess::deny();
        }
        $before = $this->categoryIds();
        if ($before === $ids) {
            return;
        }
        $names = EmployeeCategory::withTrashed()->pluck('name', 'id');
        $label = function (array $list) use ($names) {
            return $list ? collect($list)->map(function ($id) use ($names) {
                return $names[$id] ?? 'Category';
            })->sort()->implode(', ') : 'All categories';
        };
        DB::table('category_links')->where('linkable_type', static::class)->where('linkable_id', $this->getKey())->delete();
        foreach ($ids as $id) {
            DB::table('category_links')->insert(['linkable_type' => static::class, 'linkable_id' => $this->getKey(), 'employee_category_id' => $id]);
        }
        self::$categoryLinkMap = [];
        app(\App\Support\ActivityLogger::class)->extraChanges($this, ['Applies To' => [$label($before), $label($ids)]]);
    }

    /** "All categories", or the categories' names. */
    public function categoriesLabel(): string
    {
        $names = EmployeeCategory::withTrashed()->whereIn('id', $this->categoryIds())->pluck('name');

        return $names->isEmpty() ? 'All categories' : $names->sort()->implode(', ');
    }

    /** Without the "only what the category user may see" limit (salary of a record that is already visible). */
    public static function scopeName(): string
    {
        return 'employee_category_links';
    }
}
