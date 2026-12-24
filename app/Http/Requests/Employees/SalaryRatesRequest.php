<?php

namespace App\Http\Requests\Employees;

use App\Models\SalaryHead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Add Salary form: every head from one date (rates[<head id>][value|type]). */
class SalaryRatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'exists:employees,id'],
            // Needed for the first salary; later only for a changed head without its own date.
            'effective_from' => array_merge(['nullable'], self::dateRules()),
            'income_tax_applicable' => ['nullable', 'boolean'],
            'rates' => ['required', 'array'],
            'rates.*.value' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rates.*.type' => ['nullable', 'in:amount,percent'],
            // Each head may start on its own date; empty = the form's Effective From.
            'rates.*.from' => array_merge(['nullable'], self::dateRules()),
        ];
    }

    /** A real salary date: not before 2000 and at most two years ahead (stops typing slips like 4444). */
    public static function dateRules(): array
    {
        return ['date', 'after_or_equal:2000-01-01', 'before_or_equal:' . now()->addYears(2)->toDateString()];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // Not before the employee joined.
            $joined = optional(\App\Models\Employee::find($this->input('employee_id')))->joining_date;
            foreach (array_merge(['effective_from' => $this->input('effective_from')], collect((array) $this->input('rates', []))->mapWithKeys(function ($input, $headId) {
                return ["rates.$headId.from" => $input['from'] ?? null];
            })->all()) as $field => $date) {
                if ($joined && $date && strtotime($date) !== false && $date < $joined->toDateString()) {
                    $validator->errors()->add($field, __('messages.salary_master.before_joining', ['date' => $joined->format('d M Y')]));
                }
            }

            $this->checkDates($validator);

            $basic = SalaryHead::where('code', SalaryHead::BASIC)->value('id');
            if ((float) $this->input("rates.$basic.value") <= 0) {
                $validator->errors()->add("rates.$basic.value", __('messages.salary_master.basic_required'));
            }
            // A head for other Employee Categories only cannot be given to this employee.
            $employee = \App\Models\Employee::find($this->input('employee_id'));
            $heads = SalaryHead::withoutGlobalScope(SalaryHead::scopeName())->whereIn('id', array_keys((array) $this->input('rates', [])))->get()->keyBy('id');
            foreach ((array) $this->input('rates', []) as $headId => $input) {
                if (($input['type'] ?? 'amount') === 'percent' && (float) ($input['value'] ?? 0) > 100) {
                    $validator->errors()->add("rates.$headId.value", __('messages.salary_master.percent_too_high'));
                }
                $head = $heads->get((int) $headId);
                if ($employee && $head && (string) ($input['value'] ?? '') !== '' && ! $head->appliesToCategory($employee->employee_category_id)) {
                    $validator->errors()->add("rates.$headId.value", __('messages.salary_master.head_other_category', ['head' => $head->name]));
                }
            }
        });
    }

    /** Every head that changes needs a date: its own, or the form's Effective From. */
    private function checkDates(Validator $validator): void
    {
        $employee = \App\Models\Employee::find($this->input('employee_id'));
        if (! $employee || $this->filled('effective_from')) {
            return;
        }
        $current = \App\Support\SalaryStructure::at($employee, today()) ?: \App\Support\SalaryStructure::latest($employee);
        if (! $current) {
            $validator->errors()->add('effective_from', __('messages.salary_master.first_salary_date'));

            return;
        }
        $running = $current->rates->keyBy('salary_head_id');
        foreach ((array) $this->input('rates', []) as $headId => $input) {
            if (! empty($input['from'])) {
                continue;
            }
            $value = (float) ($input['value'] ?? 0);
            $percent = ($input['type'] ?? 'amount') === 'percent';
            $now = $running->get((int) $headId);
            $same = $now
                ? $value > 0 && ($percent ? (float) $now->rate === $value && $now->rate !== null : (float) $now->amount === $value && $now->rate === null)
                : $value <= 0;
            if (! $same) {
                $validator->errors()->add("rates.$headId.from", __('messages.salary_master.head_date_needed'));
            }
        }
    }

    /** head id => [value, type] for the heads in the form. */
    public function rates(): array
    {
        return (array) $this->validated()['rates'];
    }
}
