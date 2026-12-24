<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Holiday;
use Carbon\Carbon;

/**
 * Weekly off days. The company's weekly off (Sunday) applies to everyone, except an employee
 * who has an own weekly off day (employees.weekly_off_day), e.g. Monday: then only that day is off.
 * Weekly off is a paid day off, like a holiday.
 */
class WeeklyOff
{
    public const DAYS = [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];

    /** @var array|null company weekly off days for this request */
    private static $default;

    /**
     * Company weekly off = the active "weekly off" rules of the Holiday Calendar (e.g. Every Sunday).
     * Only when the calendar has no weekly-off rule at all does the config default apply.
     */
    public static function defaultDays(): array
    {
        if (self::$default === null) {
            // A deleted rule still counts as "set up": deleting the only rule means no company weekly off.
            $rules = Holiday::withTrashed()->where('type', 'weekly_off')->get(['holiday_date', 'status', 'deleted_at']);
            $days = $rules->isEmpty()
                ? config('payroll.payroll_rules.weekly_off_days', [0])
                : $rules->where('status', PayrollConstants::STATUS_ACTIVE)->whereNull('deleted_at')->map(function (Holiday $rule) {
                    return (int) $rule->holiday_date->dayOfWeek;
                })->all();
            self::$default = array_values(array_unique(array_map('intval', $days)));
            sort(self::$default);
        }

        return self::$default;
    }

    /** Date that stores a weekly-off rule for this weekday (1970-01-04 is a Sunday). */
    public static function ruleDate(int $weekday): string
    {
        return Carbon::create(1970, 1, 4)->addDays($weekday)->toDateString();
    }

    /** Weekly off days (0-6) of this employee. */
    public static function daysFor(?Employee $employee): array
    {
        return $employee && $employee->weekly_off_day !== null ? [(int) $employee->weekly_off_day] : self::defaultDays();
    }

    public static function isOff(?Employee $employee, Carbon $date): bool
    {
        return in_array((int) $date->dayOfWeek, self::daysFor($employee), true);
    }

    /** "Sunday", "Monday"…: shown as the remark / title of a weekly off day. */
    public static function label(Carbon $date): string
    {
        return self::DAYS[(int) $date->dayOfWeek];
    }

    public static function options(): array
    {
        $default = implode(' & ', array_map(function ($day) {
            return self::DAYS[$day];
        }, self::defaultDays())) ?: 'none';

        return ['' => 'Company default (' . $default . ')'] + self::DAYS;
    }

    /** Company setting changed in this request (tests, holiday rule saved). */
    public static function forget(): void
    {
        self::$default = null;
    }
}
