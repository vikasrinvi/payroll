<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $attendance = $this->route('attendance');

        return [
            'employee_id' => ['required', 'exists:employees,id'],
            'attendance_date' => [
                'required',
                'date',
                Rule::unique('attendance_entries', 'attendance_date')
                    ->where('employee_id', $this->input('employee_id'))
                    ->ignore(optional($attendance)->id),
            ],
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::attendanceStatusOptions())],
            'leave_type_id' => ['nullable', 'exists:leave_types,id'],
            'leave_day_part' => ['nullable', 'in:full,first_half,second_half'],
            'in_time' => ['nullable', 'date_format:H:i'],
            'out_time' => ['nullable', 'date_format:H:i'],
            'work_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
