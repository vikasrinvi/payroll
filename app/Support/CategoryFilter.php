<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\EmployeeCategory;

/**
 * Employee Category filter of the lists and sheets: the categories of the master (Employee Categories) and
 * one choice for employees with no category or one that was removed from the master. Each list opens with
 * the default category (Settings → Default Employee Category) picked.
 */
class CategoryFilter
{
    public const NONE = 'none';

    /** Settings key of the default category: a category id, or ALL for all categories. */
    public const SETTING = 'default_employee_category';

    public const ALL = 'all';

    public static function options(): array
    {
        // A category user: only their own category (no "no category" choice).
        if (CategoryAccess::limited()) {
            return EmployeeCategory::forSelect();
        }

        return EmployeeCategory::forSelect() + [self::NONE => 'No category / removed category'];
    }

    /**
     * The category a list opens with, or null for all: Settings → Default Employee Category, else (nothing
     * saved there, or that category was removed) the setup value config payroll.defaults.employee_category.
     */
    public static function defaultKey(): ?string
    {
        $limit = CategoryAccess::limit();
        if ($limit !== null) {
            return (string) $limit;
        }
        $saved = (string) (app(\App\Repositories\SettingRepository::class)->all()[self::SETTING] ?? '');
        if ($saved === self::ALL) {
            return null;
        }
        if ($saved !== '' && EmployeeCategory::where('status', 1)->whereKey($saved)->exists()) {
            return $saved;
        }
        $name = trim((string) config('payroll.defaults.employee_category'));
        if ($name === '') {
            return null;
        }
        $id = EmployeeCategory::where('status', 1)->where('name', $name)->value('id');

        return $id ? (string) $id : null;
    }

    /** As defaultKey(), as the list a multi-select filter starts with. */
    public static function defaultKeys(): array
    {
        $key = self::defaultKey();

        return $key === null ? [] : [$key];
    }

    /**
     * The categories picked in a GET filter (name[]): the default when the filter was not sent at all, none
     * (= everyone) when it was sent empty (the form always sends an empty name[] for that).
     */
    public static function picked($request, string $name = 'cat'): array
    {
        if (! $request || ! $request->query->has($name)) {
            return self::defaultKeys();
        }
        $options = self::options();

        return array_values(array_unique(array_filter(array_map('strval', (array) $request->query($name)), function ($key) use ($options) {
            return $key !== '' && array_key_exists($key, $options);
        })));
    }

    /** The filter as a query value that keeps it on the next page (an empty pick is kept as ['']). */
    public static function query(array $picked): array
    {
        return $picked ?: [''];
    }

    /** Limits an employees query to the picked categories ("none" = no category / a removed one). */
    public static function apply($query, array $keys, string $column = 'employees.employee_category_id'): void
    {
        if (! $keys) {
            return;
        }
        $ids = array_map('intval', array_diff($keys, [self::NONE]));
        $none = in_array(self::NONE, $keys, true);
        $query->where(function ($where) use ($ids, $none, $column) {
            if ($ids) {
                $where->whereIn($column, $ids);
            }
            if ($none) {
                $where->orWhereNull($column)->orWhereNotIn($column, EmployeeCategory::query()->select('id'));
            }
        });
    }

    /** What a row is filtered by: its category id, or "none". */
    public static function key(Employee $employee): string
    {
        $category = $employee->category;

        return $category && ! $category->trashed() ? (string) $category->id : self::NONE;
    }
}
