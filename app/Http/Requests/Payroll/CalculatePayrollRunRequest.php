<?php

namespace App\Http\Requests\Payroll;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CalculatePayrollRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period_month' => ['required', 'date_format:Y-m'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->input('period_month')) {
                return;
            }

            $period = Carbon::createFromFormat('Y-m', $this->input('period_month'))->startOfMonth();
            $thisMonth = Carbon::today()->startOfMonth();
            // The running month only after the "month not completed" popup was accepted (allow_incomplete=1);
            // a month that has not started yet never.
            if ($period->gt($thisMonth) || ($period->eq($thisMonth) && ! $this->boolean('allow_incomplete'))) {
                $validator->errors()->add('period_month', __('messages.payroll.month_not_completed'));
            }
        });
    }
}
