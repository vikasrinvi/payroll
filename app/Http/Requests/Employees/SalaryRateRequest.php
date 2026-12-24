<?php

namespace App\Http\Requests\Employees;

use App\Models\EmployeeSalaryRate;
use App\Models\SalaryHead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Correction of one rate row: a fixed amount or a % of Basic, and its dates. */
class SalaryRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rate_type' => ['required', 'in:amount,percent'],
            'value' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'effective_from' => array_merge(['required'], SalaryRatesRequest::dateRules()),
            'effective_to' => array_merge(['nullable', 'after_or_equal:effective_from'], SalaryRatesRequest::dateRules()),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            /** @var EmployeeSalaryRate $rate */
            $rate = $this->route('salaryRate');
            $percent = $this->input('rate_type') === 'percent';
            if ($percent && $rate->head->code === SalaryHead::BASIC) {
                $validator->errors()->add('rate_type', __('messages.salary_master.basic_is_amount'));
            }
            if ($percent && (float) $this->input('value') > 100) {
                $validator->errors()->add('value', __('messages.salary_master.percent_too_high'));
            }

            // The same head may not have two rows on one day.
            $from = $this->input('effective_from');
            $to = $this->input('effective_to') ?: '9999-12-31';
            $overlap = EmployeeSalaryRate::where('employee_id', $rate->employee_id)
                ->where('salary_head_id', $rate->salary_head_id)
                ->where('id', '!=', $rate->id)
                ->overlapping($from, $to)
                ->exists();
            if ($from && $overlap) {
                $validator->errors()->add('effective_from', __('messages.salary_master.rate_overlaps', ['head' => $rate->head->name]));
            }
        });
    }
}
