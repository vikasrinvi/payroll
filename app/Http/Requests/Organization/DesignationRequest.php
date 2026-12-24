<?php

namespace App\Http\Requests\Organization;

use App\Repositories\OrganizationRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DesignationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(OrganizationRepository $organization): array
    {
        $designation = $this->route('designation');
        $companyId = $designation ? $designation->company_id : $organization->defaultCompany()->id;

        return [
            'code' => [
                'required',
                'string',
                'max:40',
                new \App\Rules\FieldRule('code'),
                Rule::unique('designations', 'code')
                    ->where('company_id', $companyId)
                    ->ignore(optional($designation)->id),
            ],
            'title' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::activeInactiveOptions())],
        ];
    }
}
