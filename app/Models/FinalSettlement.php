<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Full & Final settlement of a separated employee (one per employee). */
class FinalSettlement extends Model
{
    use \App\Models\Concerns\HasAuditTrail, \App\Models\Concerns\BelongsToEmployeeCategory;

    public const STATUS_DRAFT = 1;
    public const STATUS_SETTLED = 2;

    protected $fillable = [
        'employee_id', 'separation_date', 'monthly_gross', 'monthly_basic_da', 'leave_days', 'leave_encashment',
        'service_years', 'gratuity_years', 'gratuity', 'notice_days_required', 'notice_days_served', 'notice_recovery',
        'loan_recovery', 'other_earnings', 'other_earnings_note', 'other_deductions', 'other_deductions_note',
        'net_payable', 'meta', 'status', 'settled_at', 'settled_by', 'remarks',
    ];

    protected $casts = [
        'separation_date' => 'date',
        'monthly_gross' => 'decimal:2',
        'monthly_basic_da' => 'decimal:2',
        'leave_days' => 'decimal:2',
        'leave_encashment' => 'decimal:2',
        'service_years' => 'decimal:2',
        'gratuity_years' => 'integer',
        'gratuity' => 'decimal:2',
        'notice_days_required' => 'integer',
        'notice_days_served' => 'integer',
        'notice_recovery' => 'decimal:2',
        'loan_recovery' => 'decimal:2',
        'other_earnings' => 'decimal:2',
        'other_deductions' => 'decimal:2',
        'net_payable' => 'decimal:2',
        'meta' => 'array',
        'status' => 'integer',
        'settled_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function settledBy()
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function isSettled(): bool
    {
        return $this->status === self::STATUS_SETTLED;
    }

    public function totalEarnings(): float
    {
        return round((float) $this->leave_encashment + (float) $this->gratuity + (float) $this->other_earnings, 2);
    }

    public function totalDeductions(): float
    {
        return round((float) $this->notice_recovery + (float) $this->loan_recovery + (float) $this->other_deductions, 2);
    }
}
