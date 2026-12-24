<?php

namespace App\Http\Requests\Employees;

use App\Http\Requests\Employees\Concerns\HandlesPfIdentifiers;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmployeeRequest extends FormRequest
{
    use HandlesPfIdentifiers;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_code' => ['required', 'string', 'max:40', new \App\Rules\FieldRule('code'), 'unique:employees,employee_code'],
            'name' => ['required', 'string', 'max:160', new \App\Rules\FieldRule('person_name')],
            'joining_date' => ['required', 'date'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'designation' => ['nullable', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::employeeStatusOptions())],
        ] + $this->pfRules();
    }
}
