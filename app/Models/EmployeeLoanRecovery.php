<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one salary month recovered of a loan / advance (one row per loan and month). */
class EmployeeLoanRecovery extends Model
{
    /** Month value of the balance recovered in the Full & Final settlement. */
    public const FINAL_SETTLEMENT = 'F&F';

    protected $fillable = ['employee_loan_id', 'payroll_employee_id', 'month', 'amount'];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /** "Oct 2026" or "Full & Final" */
    public function monthLabel(): string
    {
        return $this->month === self::FINAL_SETTLEMENT ? 'Full & Final' : \Carbon\Carbon::createFromFormat('Y-m', $this->month)->format('M Y');
    }

    public function loan()
    {
        return $this->belongsTo(EmployeeLoan::class, 'employee_loan_id')->withTrashed();
    }

    public function payrollEmployee()
    {
        return $this->belongsTo(PayrollEmployee::class);
    }
}
