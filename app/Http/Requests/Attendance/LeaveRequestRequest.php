<?php

namespace App\Http\Requests\Attendance;

use App\Repositories\AttendanceRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LeaveRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'exists:employees,id'],
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'message_subject' => ['nullable', 'string', 'max:180'],
            'message_body' => ['nullable', 'string', 'max:3000'],
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::leaveStatusOptions())],
        ];
    }

    public function messages(): array
    {
        return [
            'end_date.after_or_equal' => __('messages.leave.end_before_start'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $attendance = app(AttendanceRepository::class);
            $overlap = $attendance->overlappingLeaveRequest(
                (int) $this->input('employee_id'),
                $this->input('start_date'),
                $this->input('end_date'),
                optional($this->route('leaveRequest'))->id
            );

            if ($overlap) {
                $validator->errors()->add('start_date', __('messages.leave.overlap', [
                    'from' => $overlap->start_date->format('d M Y'),
                    'to' => $overlap->end_date->format('d M Y'),
                ]));
            }

            if ($attendance->countLeaveDays($this->input('start_date'), $this->input('end_date'), (int) $this->input('employee_id') ?: null) <= 0) {
                $validator->errors()->add('start_date', __('messages.leave.only_offs'));
            }
        });
    }
}
