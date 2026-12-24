<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceEntry extends Model
{
    use \App\Models\Concerns\HasAuditTrail, \App\Models\Concerns\BelongsToEmployeeCategory;

    protected $fillable = [
        'employee_id',
        'attendance_date',
        'status',
        'leave_type_id',
        'leave_day_part',
        'in_time',
        'out_time',
        'work_hours',
        'remarks',
    ];

    protected $casts = [
        'status' => 'integer',
        'attendance_date' => 'date',
        'work_hours' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType()
    {
        // Also a hidden type (e.g. Compensatory Off switched off in Settings) for records already using it.
        return $this->belongsTo(LeaveType::class)->withoutGlobalScope('comp_off');
    }
}
