<?php

namespace App\Tables;

use App\Models\Holiday;
use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;

class HolidaysTable extends StatusMasterTable
{
    public function key(): string { return 'holidays'; }

    public function permission(): string { return 'attendance.view'; }

    protected function query(): Builder
    {
        return Holiday::query()->when(\App\Support\HolidayCalendar::hasCategory(), function ($query) {
            $query->with('categories');
        });
    }

    public function rowsView(): string { return 'attendance.partials.holiday-rows'; }

    protected function sorts(): array
    {
        return ['date' => 'holiday_date', 'name' => 'name', 'type' => 'type', 'status' => 'status'];
    }

    public function defaultSort(): array { return ['date', 'desc']; }

    protected function searchColumns(): array { return ['name', 'type']; }

    public function filters(): array
    {
        $for = \App\Support\HolidayCalendar::hasCategory()
            ? ['for' => ['label' => 'Holiday For', 'options' => ['all' => 'All categories'] + \App\Models\EmployeeCategory::forSelect()]]
            : [];

        return parent::filters() + $for + [
            'type' => ['label' => 'Type', 'options' => collect(config('payroll.forms.holiday'))->firstWhere('name', 'type')['options'] ?? []],
            'year' => ['label' => 'Year', 'options' => Holiday::where('type', '!=', 'weekly_off')
                ->selectRaw('YEAR(holiday_date) as y')->distinct()->orderByDesc('y')->pluck('y', 'y')->all()],
        ];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        parent::applyFilter($query, $name, $values);
        if ($name === 'for') {
            $query->where(function ($where) use ($values) {
                $ids = array_values(array_filter(array_map('intval', $values)));
                if (in_array('all', $values, true)) {
                    $where->orWhereDoesntHave('categories');
                }
                if ($ids) {
                    $where->orWhereHas('categories', function ($category) use ($ids) {
                        $category->whereIn('employee_categories.id', $ids);
                    });
                }
            });
        } elseif ($name === 'type') {
            $query->whereIn('type', $values);
        } elseif ($name === 'year') {
            $query->whereIn(\Illuminate\Support\Facades\DB::raw('YEAR(holiday_date)'), array_map('intval', $values));
        }
    }

    /**
     * Per holiday id: its category ids ([] = everyone) and whether the signed-in user may edit / remove it (a
     * category user only a holiday that is exactly their own category's).
     */
    public function viewData(\Illuminate\Support\Collection $rows): array
    {
        $hasCategory = \App\Support\HolidayCalendar::hasCategory();
        $limit = \App\Support\CategoryAccess::limit();
        $info = [];
        foreach ($rows as $holiday) {
            $ids = $hasCategory ? $holiday->categoryIds() : [];
            $info[$holiday->id] = [
                'categories' => $ids,
                'can_change' => $limit === null || ($holiday->type !== 'weekly_off' && $ids === [$limit]),
            ];
        }

        return ['holidayInfo' => $info];
    }

    public function csvColumns(): array
    {
        return [
            'Date' => function ($h) { return $h->type === 'weekly_off' ? 'Every ' . \App\Support\WeeklyOff::label($h->holiday_date) : optional($h->holiday_date)->format('d-m-Y'); },
            'Holiday' => function ($h) { return $h->name; },
            'Holiday For' => function ($h) { return $h->type === 'weekly_off' ? 'All categories' : $h->forLabel(); },
            'Type' => function ($h) { return ucfirst(str_replace('_', ' ', $h->type)); },
            'Status' => function ($h) { return PayrollConstants::statusLabel($h->status); },
        ];
    }
}
