<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollComponent extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\HasEmployeeCategories;

    protected $fillable = [
        'code',
        'name',
        'component_type',
        'pay_treatment',
        'salary_treatment_id',
        'calculation_type',
        'formula',
        'amount',
        'sequence',
        'is_active',
        'meta',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'sequence' => 'integer',
        'is_active' => 'boolean',
        'meta' => 'array',
    ];

    /** Components of a feature that is switched off (bonus): not calculated and not listed. */
    public static function hiddenCodes(): array
    {
        return config('payroll.payroll_rules.bonus.enabled') ? [] : ['bonus'];
    }

    public function scopeShown($query)
    {
        return $query->whereNotIn('code', self::hiddenCodes());
    }

    /** Salary treatment master row: its name is shown, its effect is used by payroll. */
    public function salaryTreatment()
    {
        return $this->belongsTo(SalaryTreatment::class, 'salary_treatment_id')->withTrashed();
    }

    protected static function booted()
    {
        // pay_treatment keeps the effect code that payroll works with.
        static::saving(function (self $component) {
            if ($component->isDirty('salary_treatment_id') && $component->salary_treatment_id) {
                $component->pay_treatment = optional(SalaryTreatment::withTrashed()->find($component->salary_treatment_id))->effect ?: $component->pay_treatment;
            }
        });
    }
}
