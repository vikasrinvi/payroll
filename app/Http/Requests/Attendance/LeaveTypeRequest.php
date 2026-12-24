<?php

namespace App\Http\Requests\Attendance;

use App\Repositories\OrganizationRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeaveTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(OrganizationRepository $organization): array
    {
        $leaveType = $this->route('leaveType');
        $companyId = $leaveType ? $leaveType->company_id : $organization->defaultCompany()->id;

        return [
            'code' => [
                'required',
                'string',
                'max:40',
                new \App\Rules\FieldRule('leave_code'),
                Rule::unique('leave_types', 'code')
                    ->where('company_id', $companyId)
                    ->ignore(optional($leaveType)->id),
            ],
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'is_paid' => ['required', 'boolean'],
            'annual_quota' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::activeInactiveOptions())],
        ];
    }
}
