<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One salary head of one employee for a period (Salary Master): a fixed monthly amount, or a
 * rate in % of Basic. A new amount from a date closes the head's running row the day before,
 * so every head keeps its own history.
 */
class EmployeeSalaryRate extends Model
{
    use \App\Models\Concerns\HasAuditTrail, \App\Models\Concerns\BelongsToEmployeeCategory;

    protected $fillable = [
        'employee_id',
        'salary_head_id',
        'amount',
        'rate',
        'effective_from',
        'effective_to',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'rate' => 'decimal:3',
        'effective_from' => 'date',
        'effective_to' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function head()
    {
        // The employee's own rate: its head is read even when it is limited to other categories.
        return $this->belongsTo(SalaryHead::class, 'salary_head_id')->withTrashed()->withoutGlobalScope(SalaryHead::scopeName());
    }

    /** Rows in force for any day between $start and $end. */
    public function scopeOverlapping($query, string $start, string $end)
    {
        return $query->whereDate('effective_from', '<=', $end)
            ->where(function ($open) use ($start) {
                $open->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start);
            });
    }

    /** "12.5% of Basic" or the amount. */
    public function label(): string
    {
        return $this->rate !== null
            ? rtrim(rtrim(number_format((float) $this->rate, 3), '0'), '.') . '% of Basic'
            : \App\Support\Money::format($this->amount);
    }
}
