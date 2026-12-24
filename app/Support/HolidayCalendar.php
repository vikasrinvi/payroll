<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Holiday;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Dated holidays (not the weekly-off rules) and whom they are for. A holiday with no Employee Category is
 * for everyone; one with categories is only for those categories' employees (a holiday may be for several
 * categories at once). Attendance, leave days and salary ask here for the holidays of one employee.
 */
class HolidayCalendar
{
    /** @var array range => Collection of rows (date, categories, name) */
    private static $memo = [];

    /** @var bool|null */
    private static $hasCategory = null;

    /** A holiday was added, changed or removed. */
    public static function forget(): void
    {
        self::$memo = [];
    }

    /** Whether migration 2026_11_13_000001 (and its 000002 follow-up) has run. */
    public static function hasCategory(): bool
    {
        if (self::$hasCategory === null) {
            self::$hasCategory = \Illuminate\Support\Facades\Schema::hasTable('holiday_categories');
        }

        return self::$hasCategory;
    }

    /**
     * Active holidays from $start to $end, every category (never limited by who is signed in: an employee's
     * days off do not change with who looks at them).
     *
     * @return Collection of objects {date: Y-m-d, categories: int[] ([] = every category), name}
     */
    public static function rows(Carbon $start, Carbon $end): Collection
    {
        // Read once per request (a new request, or a new test, reads again).
        $key = (app()->bound('request') ? spl_object_id(app('request')) : 0) . '|' . $start->toDateString() . '|' . $end->toDateString();
        if (! isset(self::$memo[$key])) {
            if (count(self::$memo) > 50) {
                self::$memo = [];
            }
            $hasCategory = self::hasCategory();
            self::$memo[$key] = Holiday::withoutGlobalScope(\App\Models\Scopes\HolidayCategoryScope::class)
                ->where('status', PayrollConstants::STATUS_ACTIVE)
                ->where('type', '!=', 'weekly_off')
                ->whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
                ->when($hasCategory, function ($query) {
                    $query->with('categories:id');
                })
                ->orderBy('holiday_date')
                ->get()
                ->map(function (Holiday $holiday) use ($hasCategory) {
                    return (object) [
                        'date' => Carbon::parse($holiday->holiday_date)->toDateString(),
                        'categories' => $hasCategory ? $holiday->categoryIds() : [],
                        'name' => $holiday->name,
                    ];
                });
        }

        return self::$memo[$key];
    }

    /** date => name: the holidays of this category's employees (no category = only the holidays for everyone). */
    public static function forCategory(?int $categoryId, Carbon $start, Carbon $end): Collection
    {
        return self::rows($start, $end)
            ->filter(function ($row) use ($categoryId) {
                return empty($row->categories) || ($categoryId && in_array($categoryId, $row->categories, true));
            })
            // A date with both: the employee's own category's holiday wins.
            ->sortBy(function ($row) {
                return empty($row->categories) ? 0 : 1;
            })
            ->mapWithKeys(function ($row) {
                return [$row->date => $row->name];
            })
            ->sortKeys();
    }

    /** date => name: the holidays of this employee. */
    public static function forEmployee(?Employee $employee, Carbon $start, Carbon $end): Collection
    {
        return self::forCategory($employee && $employee->employee_category_id ? (int) $employee->employee_category_id : null, $start, $end);
    }

    /** Y-m-d dates of this employee's holidays. */
    public static function datesFor(?Employee $employee, Carbon $start, Carbon $end): array
    {
        return self::forEmployee($employee, $start, $end)->keys()->all();
    }

    /**
     * date => name of a holiday of any category the signed-in user may see, for headers and counts:
     * "Holi (Factory)" for a category's holiday, "Holi (Factory, HQ Staff)" for several.
     */
    public static function anyCategory(Carbon $start, Carbon $end): Collection
    {
        $limit = CategoryAccess::limit();
        $names = \App\Models\EmployeeCategory::withTrashed()->pluck('name', 'id');

        return self::rows($start, $end)
            ->filter(function ($row) use ($limit) {
                return $limit === null || empty($row->categories) || in_array($limit, $row->categories, true);
            })
            ->groupBy('date')
            ->map(function (Collection $rows) use ($names) {
                return $rows->map(function ($row) use ($names) {
                    if (empty($row->categories)) {
                        return $row->name;
                    }

                    return $row->name . ' (' . collect($row->categories)->map(function ($id) use ($names) {
                        return $names[$id] ?? 'Category';
                    })->sort()->implode(', ') . ')';
                })->implode(', ');
            });
    }
}
