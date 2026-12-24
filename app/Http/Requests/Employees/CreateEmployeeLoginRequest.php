<?php

namespace App\Http\Requests\Employees;

use App\Repositories\EmployeeRepository;
use Illuminate\Foundation\Http\FormRequest;

class CreateEmployeeLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(EmployeeRepository $employees): array
    {
        $employee = $this->route('employee');
        $existingUser = $employee->email ? $employees->findUserByEmail($employee->email) : null;

        // Only a role of the employee's own category (Internal when they have none).
        $roles = app(\App\Repositories\RbacRepository::class)->loginRoles($employee, $this->user())->pluck('id')->all();

        return [
            'password' => [$existingUser ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'role_id' => ['required', 'integer', \Illuminate\Validation\Rule::in($roles)],
        ];
    }

    public function messages(): array
    {
        $group = \App\Repositories\RbacRepository::employeeGroup($this->route('employee'));
        $name = $group === \App\Models\Role::INTERNAL ? 'Internal' : (string) optional($this->route('employee')->category)->name;

        return [
            'role_id.required' => __('messages.rbac.no_login_role', ['group' => $name]),
            'role_id.in' => __('messages.rbac.login_role_category', ['name' => $this->route('employee')->name, 'category' => $name]),
        ];
    }
}
