<?php

namespace App\Support;

use App\Models\Employee;
use Illuminate\Support\HtmlString;

/**
 * Every employee drop-down gets an Employee Category drop-down before it (public/js/employee-picker.js):
 * it opens on the default category (Office Staff) and the employee list shows only that category.
 * Usage on the <select>: {{ \App\Support\EmployeePicker::attributes() }}.
 */
class EmployeePicker
{
    /** Read once per request (several drop-downs on a page share it). */
    private static ?array $map = null;

    private static ?int $mapRequest = null;

    /** employee id => category key of CategoryFilter::options() (a removed / missing category is "none"). */
    public static function categoryMap(): array
    {
        $request = spl_object_id(request());
        if (self::$map === null || self::$mapRequest !== $request) {
            self::$mapRequest = $request;
            $valid = array_map('strval', array_keys(CategoryFilter::options()));
            self::$map = Employee::query()->pluck('employee_category_id', 'id')->map(function ($categoryId) use ($valid) {
                $key = (string) $categoryId;

                return $categoryId !== null && in_array($key, $valid, true) ? $key : CategoryFilter::NONE;
            })->all();
        }

        return self::$map;
    }

    /**
     * @param  string|null  $source  CSS selector of a category filter already on the page (Reports): the list
     *                               follows it instead of getting a drop-down of its own.
     */
    public static function attributes(?string $source = null): HtmlString
    {
        $attributes = [
            'data-employee-select' => '',
            'data-employee-categories' => json_encode(self::categoryMap(), JSON_FORCE_OBJECT),
        ];
        if ($source) {
            $attributes['data-category-source'] = $source;
        } else {
            $attributes['data-category-options'] = json_encode(collect(CategoryFilter::options())->map(function ($name, $key) {
                return ['id' => (string) $key, 'name' => $name];
            })->values());
            $attributes['data-category-default'] = (string) CategoryFilter::defaultKey();
        }

        return new HtmlString(collect($attributes)->map(function ($value, $name) {
            return $name . '="' . e($value) . '"';
        })->implode(' '));
    }
}
