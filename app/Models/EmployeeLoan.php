<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * A loan or salary advance given to an employee, recovered from salary by a monthly EMI
 * from start_month until nothing is left. Paused = no EMI until switched back on.
 */
class EmployeeLoan extends Model
{
    use \App\Models\Concerns\HasAuditTrail, \App\Models\Concerns\BelongsToEmployeeCategory;

    public const STATUS_ACTIVE = 1;
    public const STATUS_PAUSED = 2;
    public const STATUS_CLOSED = 3;

    public const TYPES = ['loan' => 'Loan', 'advance' => 'Salary Advance'];

    protected $fillable = ['employee_id', 'loan_type', 'amount', 'emi_amount', 'start_month', 'given_on', 'status', 'remarks'];

    protected $casts = [
        'amount' => 'decimal:2',
        'emi_amount' => 'decimal:2',
        'given_on' => 'date',
        'status' => 'integer',
    ];

    public static function statusOptions(): array
    {
        return [self::STATUS_ACTIVE => 'Active', self::STATUS_PAUSED => 'Paused', self::STATUS_CLOSED => 'Closed'];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function recoveries()
    {
        return $this->hasMany(EmployeeLoanRecovery::class);
    }

    /** Payslip / paysheet line name. */
    public function itemName(): string
    {
        return $this->loan_type === 'advance' ? 'Advance Recovery' : 'Loan Recovery';
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->loan_type] ?? ucfirst($this->loan_type);
    }

    /** Recovered so far (every month with a recovery, or all but one month). */
    public function recovered(?string $exceptMonth = null): float
    {
        $recoveries = $this->relationLoaded('recoveries') ? $this->recoveries : $this->recoveries()->get();

        return round((float) $recoveries->where('month', '!=', $exceptMonth)->sum('amount'), 2);
    }

    public function balance(): float
    {
        return max(0.0, round((float) $this->amount - $this->recovered(), 2));
    }

    /** Whether an EMI is cut in this salary month (active and started). */
    public function recoversIn(string $month): bool
    {
        return $this->status === self::STATUS_ACTIVE && $this->start_month <= $month;
    }

    /** "Oct 2026" */
    public function startLabel(): string
    {
        return Carbon::createFromFormat('Y-m', $this->start_month)->format('M Y');
    }

    /** Status shown on the page: a fully recovered active loan reads "Recovered". */
    public function statusLabel(): string
    {
        if ($this->status === self::STATUS_ACTIVE && $this->balance() <= 0) {
            return 'Recovered';
        }

        return self::statusOptions()[$this->status] ?? '-';
    }
}
