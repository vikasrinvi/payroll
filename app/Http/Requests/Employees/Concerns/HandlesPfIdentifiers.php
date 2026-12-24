<?php

namespace App\Http\Requests\Employees\Concerns;

use App\Models\Employee;
use Illuminate\Validation\Rule;

/**
 * UAN and PF member ID are optional. When a member ID is given, its last 4
 * digits become the employee code (the code field is ignored in that case).
 */
trait HandlesPfIdentifiers
{
    public static function memberIdCode(?string $memberId): ?string
    {
        return $memberId && preg_match('/(\d{4})$/', $memberId, $match) ? $match[1] : null;
    }

    protected function prepareForValidation(): void
    {
        // Form sends Active / Inactive + the stage of an active employee; stored as one status code.
        if ($this->has('employment_status')) {
            $stage = (int) $this->input('employment_stage');
            $this->merge(['status' => $this->input('employment_status') === 'inactive'
                ? \App\Support\PayrollConstants::EMPLOYEE_SEPARATED
                : (array_key_exists($stage, \App\Support\PayrollConstants::employmentStageOptions()) ? $stage : \App\Support\PayrollConstants::EMPLOYEE_ACTIVE)]);
        }

        // People type these with spaces, slashes or dashes (e.g. DL/CPM/0026502/000/0001234).
        $memberId = strtoupper(preg_replace('/[\s\/\-]+/', '', (string) $this->input('pf_member_id')));
        $uan = preg_replace('/\s+/', '', (string) $this->input('uan_number'));

        $data = [
            'pf_member_id' => $memberId !== '' ? $memberId : null,
            'uan_number' => $uan !== '' ? $uan : null,
        ];

        // PAN / IFSC are upper case; numbers are stored without spaces.
        foreach (['pan_number' => true, 'bank_ifsc' => true, 'esic_ip_number' => false, 'bank_account_number' => false] as $field => $upper) {
            $value = preg_replace('/[\s\-]+/', '', (string) $this->input($field));
            $data[$field] = $value !== '' ? ($upper ? strtoupper($value) : $value) : null;
        }
        $data['bank_name'] = trim((string) $this->input('bank_name')) ?: null;

        // PF / ESIC = No: their numbers are not kept.
        $noPf = $this->has('pf_rule_id') ? ! $this->filled('pf_rule_id') : ($this->has('pf_applicable') && ! $this->boolean('pf_applicable'));
        if ($noPf) {
            $data['pf_member_id'] = null;
            $data['uan_number'] = null;
        }
        if ($this->has('esic_applicable') && ! $this->boolean('esic_applicable')) {
            $data['esic_ip_number'] = null;
        }

        $aadhaar = preg_replace('/[\s\-]+/', '', (string) $this->input('aadhaar_number'));
        $data['aadhaar_number'] = $aadhaar !== '' ? $aadhaar : null;
        // A separation date only belongs to a separated employee (e.g. rejoined = cleared).
        if ((int) $this->input('status') !== \App\Support\PayrollConstants::EMPLOYEE_SEPARATED) {
            $data['separation_date'] = null;
        }

        if ($code = self::memberIdCode($data['pf_member_id'])) {
            $data['employee_code'] = $code;
        }

        $this->merge($data);
    }

    protected function pfRules(?Employee $employee = null): array
    {
        $ignore = optional($employee)->id;
        $status = (int) $this->input('status');
        $afterJoining = $this->input('joining_date') ? 'after_or_equal:joining_date' : 'date';

        return [
            'pf_applicable' => ['nullable', 'boolean'],
            'pf_rule_id' => ['nullable', 'integer', Rule::exists('statutory_payroll_rules', 'id')->where('rule_type', 'pf')],
            'esic_applicable' => ['nullable', 'boolean'],
            'work_state' => ['nullable', Rule::in(array_keys(\App\Support\PayrollConstants::indianStates()))],
            'eps_applicable' => ['nullable', 'boolean'],
            'pt_applicable' => ['nullable', 'boolean'],
            // Up to 2 decimals (2.5 goes between 2 and 3) once the column takes them; whole numbers before that.
            'serial_no' => ['nullable', \App\Models\Employee::serialAllowsDecimals() ? 'regex:/^\d{1,6}(\.\d{1,2})?$/' : 'integer',
                'numeric', 'min:0.01', 'max:999999.99', Rule::unique('employees', 'serial_no')->ignore($ignore)],
            // Personal details.
            'father_name' => ['nullable', 'string', 'max:160', new \App\Rules\FieldRule('person_name')],
            'date_of_birth' => ['nullable', 'date', 'before:-14 years', 'after:1940-01-01'],
            'aadhaar_number' => ['nullable', new \App\Rules\FieldRule('aadhaar'), Rule::unique('employees', 'aadhaar_number')->ignore($ignore)],
            // Address in parts; the one-line text is built by the Employee model.
            'present_line1' => ['nullable', 'string', 'max:150'],
            'present_line2' => ['nullable', 'string', 'max:150'],
            'present_city' => ['nullable', 'string', 'max:80'],
            'present_district' => ['nullable', 'string', 'max:80'],
            'present_state' => ['nullable', Rule::in(array_keys(\App\Support\PayrollConstants::indianStates()))],
            'present_pincode' => ['nullable', new \App\Rules\FieldRule('pincode')],
            'permanent_line1' => ['nullable', 'string', 'max:150'],
            'permanent_line2' => ['nullable', 'string', 'max:150'],
            'permanent_city' => ['nullable', 'string', 'max:80'],
            'permanent_district' => ['nullable', 'string', 'max:80'],
            'permanent_state' => ['nullable', Rule::in(array_keys(\App\Support\PayrollConstants::indianStates()))],
            'permanent_pincode' => ['nullable', new \App\Rules\FieldRule('pincode')],
            'permanent_same_as_present' => ['nullable', 'boolean'],
            'mobile' => ['nullable', new \App\Rules\FieldRule('mobile')],
            'gender' => ['nullable', Rule::in(array_keys(\App\Support\PayrollConstants::genderOptions()))],
            'payment_mode' => ['nullable', Rule::in(array_keys(\App\Support\PayrollConstants::paymentModeOptions()))],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'employee_category_id' => ['required', 'integer', 'exists:employee_categories,id'],
            'reporting_to_id' => array_merge(['nullable', 'integer', 'exists:employees,id'], $ignore ? [Rule::notIn([$ignore])] : []),
            'is_dealer_employee' => ['nullable', 'boolean'],
            'weekly_off_day' => ['nullable', 'integer', 'between:0,6'],
            'email' => array_merge(
                $this->emailRequired($employee) ? ['required'] : ['nullable'],
                ['email', 'max:160', Rule::unique('employees', 'email')->ignore($ignore)],
                optional($employee)->user_id ? [Rule::unique('users', 'email')->ignore($employee->user_id)] : []
            ),
            // The date that goes with the status: required when that status is chosen.
            'probation_end_date' => [Rule::requiredIf($status === \App\Support\PayrollConstants::EMPLOYEE_PROBATION), 'nullable', 'date', $afterJoining],
            'notice_date' => [Rule::requiredIf($status === \App\Support\PayrollConstants::EMPLOYEE_ON_NOTICE), 'nullable', 'date', $afterJoining],
            'separation_date' => [Rule::requiredIf($status === \App\Support\PayrollConstants::EMPLOYEE_SEPARATED), 'nullable', 'date', $afterJoining],

            'uan_number' => ['nullable', new \App\Rules\FieldRule('uan'), Rule::unique('employees', 'uan_number')->ignore($ignore)],
            'pf_member_id' => ['nullable', 'string', 'max:30', new \App\Rules\FieldRule('pf_member'), Rule::unique('employees', 'pf_member_id')->ignore($ignore)],
            'pan_number' => ['nullable', new \App\Rules\FieldRule('pan'), Rule::unique('employees', 'pan_number')->ignore($ignore)],
            'esic_ip_number' => ['nullable', new \App\Rules\FieldRule('esic_ip'), Rule::unique('employees', 'esic_ip_number')->ignore($ignore)],
            'bank_name' => ['nullable', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'bank_account_number' => ['nullable', new \App\Rules\FieldRule('bank_account')],
            'bank_ifsc' => ['nullable', new \App\Rules\FieldRule('ifsc')],
        ];
    }

    /** An employee with a login must keep an email. */
    private function emailRequired(?Employee $employee): bool
    {
        return (bool) optional($employee)->user_id;
    }

    public function messages(): array
    {
        return [
            'uan_number.unique' => __('messages.employee.uan_taken'),
            'pf_member_id.unique' => __('messages.employee.pf_member_taken'),
            'pan_number.unique' => __('messages.employee.pan_taken'),
            'esic_ip_number.unique' => __('messages.employee.esic_taken'),
            'employee_code.required' => __('messages.employee.code_required'),
            'email.unique' => __('messages.employee.email_taken'),
            'aadhaar_number.unique' => __('messages.employee.aadhaar_taken'),
            'date_of_birth.before' => __('messages.employee.dob_too_young'),
            'probation_end_date.required' => __('messages.employee.status_date_required', ['date' => 'probation end date']),
            'notice_date.required' => __('messages.employee.status_date_required', ['date' => 'notice date']),
            'separation_date.required' => __('messages.employee.status_date_required', ['date' => 'separation date']),
            'employee_code.unique' => $this->codeClashMessage(),
        ];
    }

    /** When the code came from the member ID, say which employee already has those 4 digits. */
    private function codeClashMessage(): string
    {
        $code = (string) $this->input('employee_code');
        if (! $this->input('pf_member_id') || $code === '') {
            return __('messages.employee.code_taken');
        }

        $current = $this->route('employee');
        $owner = Employee::where('employee_code', $code)
            ->when($current, function ($query) use ($current) {
                $query->where('id', '!=', $current->id);
            })
            ->first();

        return __('messages.employee.code_from_member_taken', [
            'code' => $code,
            'name' => $owner ? $owner->name : __('messages.employee.another_employee'),
        ]);
    }
}
