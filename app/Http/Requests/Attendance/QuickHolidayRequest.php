<?php

namespace App\Http\Requests\Attendance;

use App\Support\CategoryAccess;
use App\Support\HolidayCalendar;
use App\Support\HolidayOverlap;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Quick Holiday Calendar: holidays[] = {date, name, type} for one "Holiday For" (all, one or several categories). */
class QuickHolidayRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (HolidayCalendar::hasCategory()) {
            // A category user's holidays are always for their own category only.
            $limit = CategoryAccess::limit();
            $this->merge(['categories' => $limit !== null ? [$limit] : array_values(array_filter((array) $this->input('categories', [])))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'holidays' => ['required', 'array', 'min:1', 'max:100'],
            'holidays.*.date' => ['required', 'date', 'distinct'],
            'holidays.*.name' => ['required', 'string', 'max:160', new \App\Rules\FieldRule('title')],
            'holidays.*.type' => ['required', 'in:public,company,restricted'],
        ] + (HolidayCalendar::hasCategory() ? [
            'categories' => ['array'],
            'categories.*' => ['integer', Rule::exists('employee_categories', 'id')->whereNull('deleted_at')],
        ] : []);
    }

    public function messages(): array
    {
        return [
            'holidays.required' => __('messages.holiday.quick_none'),
            'holidays.min' => __('messages.holiday.quick_none'),
        ];
    }

    public function attributes(): array
    {
        return [
            'holidays.*.date' => 'holiday date',
            'holidays.*.name' => 'holiday name',
            'holidays.*.type' => 'holiday type',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $categories = HolidayCalendar::hasCategory() ? (array) $this->input('categories', []) : [];
            foreach ((array) $this->input('holidays', []) as $index => $row) {
                $conflict = HolidayOverlap::find($row['date'] ?? null, $categories);
                if ($conflict) {
                    $validator->errors()->add('holidays.' . $index . '.date', $conflict);
                }
            }
        });
    }

    /** The rows to save. */
    public function holidays(): array
    {
        $categories = HolidayCalendar::hasCategory() ? array_values(array_unique(array_map('intval', $this->validated()['categories'] ?? []))) : [];

        return collect($this->validated()['holidays'])->map(function ($row) use ($categories) {
            return [
                'holiday_date' => \Carbon\Carbon::parse($row['date'])->toDateString(),
                'name' => trim($row['name']),
                'type' => $row['type'],
                'categories' => $categories,
            ];
        })->values()->all();
    }
}
