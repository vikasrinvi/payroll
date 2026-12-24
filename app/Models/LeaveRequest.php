<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequest extends Model
{
    use \App\Models\Concerns\HasAuditTrail, \App\Models\Concerns\BelongsToEmployeeCategory;

    protected $fillable = [
        'employee_id',
        'leave_type_id',
        'start_date',
        'end_date',
        'days',
        'reason',
        'message_subject',
        'message_body',
        'notify_user_ids',
        'status',
    ];

    protected $casts = [
        'status' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'days' => 'decimal:2',
        'notify_user_ids' => 'array',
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
