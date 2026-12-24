<?php

namespace App\Support;

use App\Models\Holiday;
use Carbon\Carbon;

/**
 * Whether a holiday on a date, for a set of categories ([] = every category), would double up with an
 * existing one: two holidays on the same date are fine as long as their categories never overlap (a
 * Factory holiday and an HQ Staff holiday on the same date are two different holidays; a Factory holiday
 * and an "every category" holiday on the same date are not).
 */
class HolidayOverlap
{
    /** The message for the first existing holiday this would double up with, or null when there is none. */
    public static function find(?string $date, array $categoryIds, ?int $ignoreId = null): ?string
    {
        if (! $date) {
            return null;
        }
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
        $others = Holiday::withoutGlobalScopes()->whereNull('deleted_at')
            ->where('type', '!=', 'weekly_off')
            ->whereDate('holiday_date', $date)
            ->when($ignoreId, function ($query) use ($ignoreId) {
                $query->where('id', '!=', $ignoreId);
            })
            ->when(HolidayCalendar::hasCategory(), function ($query) {
                $query->with('categories:id');
            })
            ->get();

        $dateLabel = static::dateLabel($date);
        foreach ($others as $other) {
            $otherIds = HolidayCalendar::hasCategory() ? $other->categoryIds() : [];
            $overlaps = empty($categoryIds) || empty($otherIds) || array_intersect($categoryIds, $otherIds);
            if (! $overlaps) {
                continue;
            }

            return empty($otherIds)
                ? __('messages.holiday.all_categories_has', ['date' => $dateLabel, 'name' => $other->name])
                : __('messages.holiday.date_taken', ['date' => $dateLabel]);
        }

        return null;
    }

    private static function dateLabel(string $date): string
    {
        try {
            return Carbon::parse($date)->format('d M Y');
        } catch (\Throwable $e) {
            return $date;
        }
    }
}
