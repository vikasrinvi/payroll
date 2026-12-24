<?php

namespace App\Http\Requests\Attendance;

use App\Repositories\OrganizationRepository;
use App\Support\CategoryAccess;
use App\Support\HolidayCalendar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HolidayRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->input('type') === 'weekly_off') {
            // A weekly off is stored on the Jan-1970 date of that weekday (one rule per weekday).
            $weekday = (int) $this->input('weekday', 0);
            $this->merge([
                'holiday_date' => \App\Support\WeeklyOff::ruleDate($weekday),
                'name' => $this->input('name') ?: 'Every ' . (\App\Support\WeeklyOff::DAYS[$weekday] ?? 'Sunday'),
            ]);
        }
        if (HolidayCalendar::hasCategory()) {
            // A category user's holiday is always for their own category only; a weekly off is for everyone.
            $limit = CategoryAccess::limit();
            $this->merge(['categories' => $limit !== null ? [$limit]
                : ($this->input('type') === 'weekly_off' ? [] : array_values(array_filter((array) $this->input('categories', []))))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(OrganizationRepository $organization): array
    {
        return [
            'holiday_date' => array_values(array_filter([
                Rule::requiredIf($this->input('type') !== 'weekly_off'),
                'date',
                // One weekly-off rule per weekday, as before (dated holidays: HolidayOverlap below).
                $this->input('type') === 'weekly_off'
                    ? Rule::unique('holidays', 'holiday_date')->where('type', 'weekly_off')->whereNull('deleted_at')->ignore(optional($this->route('holiday'))->id)
                    : null,
            ])),
            'name' => ['required', 'string', 'max:160', new \App\Rules\FieldRule('title')],
            // The weekly off is the whole company's: Internal users only.
            'type' => ['required', CategoryAccess::limited() ? 'in:public,company,restricted' : 'in:public,company,restricted,weekly_off'],
            'weekday' => ['nullable', 'integer', 'between:0,6'],
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::activeInactiveOptions())],
        ] + (HolidayCalendar::hasCategory() ? [
            'categories' => ['array'],
            'categories.*' => ['integer', Rule::exists('employee_categories', 'id')->whereNull('deleted_at')],
        ] : []);
    }

    public function messages(): array
    {
        return array_filter([
            'type.in' => $this->input('type') === 'weekly_off' ? __('messages.holiday.weekly_off_internal') : __('validation.in', ['attribute' => 'holiday type']),
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty() || $this->input('type') === 'weekly_off') {
                return;
            }
            $categories = HolidayCalendar::hasCategory() ? (array) $this->input('categories', []) : [];
            $conflict = \App\Support\HolidayOverlap::find($this->input('holiday_date'), $categories, optional($this->route('holiday'))->id);
            if ($conflict) {
                $validator->errors()->add('holiday_date', $conflict);
            }
        });
    }
}
