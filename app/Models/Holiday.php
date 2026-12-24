<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    use \App\Models\Concerns\HasAuditTrail;

    protected $fillable = [
        'company_id',
        'holiday_date',
        'name',
        'type',
        'status',
    ];

    protected $casts = [
        'status' => 'integer',
        'holiday_date' => 'date',
    ];

    /** @var array|null memoised category ids of this instance, after categories() has been synced/loaded */
    private $categoryIdsMemo = null;

    protected static function booted()
    {
        static::addGlobalScope(new \App\Models\Scopes\HolidayCategoryScope());
        static::deleting(function (Holiday $holiday) {
            // A category user removes only a holiday that is exactly their own category's (never one for
            // everyone, several categories, another category, nor the weekly off of the whole company).
            $limit = \App\Support\CategoryAccess::limit();
            if ($limit !== null && \App\Support\HolidayCalendar::hasCategory()
                && ($holiday->type === 'weekly_off' || $holiday->categoryIds() !== [$limit])) {
                \App\Support\CategoryAccess::deny();
            }
        });
        foreach (['saved', 'deleted', 'restored'] as $event) {
            static::$event(function () {
                \App\Support\HolidayCalendar::forget();
            });
        }
    }

    /** The Employee Categories this holiday is for; none = every category. */
    public function categories()
    {
        return $this->belongsToMany(EmployeeCategory::class, 'holiday_categories')->withTrashed();
    }

    /** Sorted category ids this holiday is for ([] = every category). Reads `categories` if already loaded. */
    public function categoryIds(): array
    {
        if ($this->categoryIdsMemo !== null) {
            return $this->categoryIdsMemo;
        }
        $ids = $this->relationLoaded('categories') ? $this->categories->pluck('id') : $this->categories()->pluck('employee_categories.id');

        return $ids->map('intval')->sort()->values()->all();
    }

    /** Sets the category ids in the pivot table and forgets the memoised/loaded value. */
    public function syncCategories(array $categoryIds): void
    {
        $before = $this->wasRecentlyCreated ? null : $this->forLabel();
        $this->categories()->sync(array_values(array_unique(array_map('intval', $categoryIds))));
        $this->categoryIdsMemo = null;
        $this->unsetRelation('categories');
        // "Holiday For" in the Activity Log, with the other changes of this holiday.
        $after = $this->forLabel();
        if ($before !== $after) {
            app(\App\Support\ActivityLogger::class)->extraChanges($this, ['Holiday For' => [$before ?? '', $after]]);
        }
    }

    /** "All categories", one category's name, or several joined by a comma. */
    public function forLabel(): string
    {
        $categories = $this->relationLoaded('categories') ? $this->categories : $this->categories()->get();

        return $categories->isEmpty() ? 'All categories' : $categories->pluck('name')->sort()->implode(', ');
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
