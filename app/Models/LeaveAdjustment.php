<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Extra leave days given to (or, if negative, taken back from) one employee for a year, e.g. Comp Off. */
class LeaveAdjustment extends Model
{
    use \App\Models\Concerns\HasAuditTrail, \App\Models\Concerns\BelongsToEmployeeCategory;

    protected $fillable = [
        'employee_id',
        'leave_type_id',
        'year',
        'days',
        'reason',
        'granted_on',
        'created_by',
    ];

    protected $casts = [
        'year' => 'integer',
        'days' => 'float',
        'granted_on' => 'date',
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
