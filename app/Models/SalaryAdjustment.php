<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** A transferred salary was too much (negative amount) or too little (positive): settled in apply_month. */
class SalaryAdjustment extends Model
{
    use \App\Models\Concerns\HasAuditTrail, \App\Models\Concerns\BelongsToEmployeeCategory;

    protected $fillable = [
        'employee_id',
        'from_month',
        'apply_month',
        'amount',
        'reason',
        'is_auto',
        'payroll_employee_id',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'is_auto' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function payrollEmployee()
    {
        return $this->belongsTo(PayrollEmployee::class);
    }

    public static function monthLabel(string $month): string
    {
        return Carbon::createFromFormat('Y-m', $month)->format('M Y');
    }

    /** Line name on the payslip of apply_month, e.g. "Arrears – Sep 2026" / "Recovery – Sep 2026". */
    /** "Sep 2026": the month that was corrected. */
    public function getFromMonthLabelAttribute(): string
    {
        return self::monthLabel((string) $this->from_month);
    }

    /** "Oct 2026": the month the correction is paid / recovered in. */
    public function getApplyMonthLabelAttribute(): string
    {
        return self::monthLabel((string) $this->apply_month);
    }

    public function itemName(): string
    {
        return __($this->amount >= 0 ? 'messages.salary_adjustment.arrears_item' : 'messages.salary_adjustment.recovery_item', [
            'month' => self::monthLabel($this->from_month),
        ]);
    }
}
