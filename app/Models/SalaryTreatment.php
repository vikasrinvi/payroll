<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How a Formula Rule line affects the salary: a name plus one of the four effects. */
class SalaryTreatment extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    protected $fillable = ['code', 'name', 'effect', 'status'];

    protected $casts = ['status' => 'integer'];

    /** The four effects payroll understands, in plain words. */
    public static function effectOptions(): array
    {
        return [
            'earning' => 'Add to gross (paid to the employee)',
            'employee_deduction' => 'Cut from net pay (shown under Deductions)',
            'ctc_deduction' => 'Cut from net pay (shown as CTC deduction)',
            'company_cost_only' => 'No effect on salary (company cost only)',
        ];
    }

    public function components()
    {
        return $this->hasMany(PayrollComponent::class, 'salary_treatment_id');
    }

    public static function forSelect(): array
    {
        return static::where('status', 1)->orderBy('id')->pluck('name', 'id')->all();
    }
}
