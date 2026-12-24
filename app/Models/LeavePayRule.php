<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * How a paid leave day (CL / EL / ML / Comp Off) is paid, by date:
 * the wage basis parts (e.g. Basic + DA) ÷ day_basis (e.g. 26). Other parts and other days
 * stay at ÷ days in the month. A new rule from a later date keeps the old months as they were.
 */
class LeavePayRule extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    protected $fillable = ['name', 'day_basis', 'wage_basis_id', 'effective_from', 'effective_to', 'status'];

    protected $casts = [
        'day_basis' => 'integer',
        'status' => 'integer',
        'effective_from' => 'date',
        'effective_to' => 'date',
    ];

    public function wageBasis()
    {
        return $this->belongsTo(WageBasis::class, 'wage_basis_id')->withTrashed();
    }

    /** The rule for a salary month: the latest one that has started by the month end and not ended before it began. */
    public static function forMonth(Carbon $start, Carbon $end): ?self
    {
        return static::with('wageBasis')
            ->where('status', 1)
            ->whereDate('effective_from', '<=', $end->toDateString())
            ->where(function ($query) use ($start) {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start->toDateString());
            })
            ->orderByDesc('effective_from')
            ->first();
    }

    /** "1 Apr 2026 onwards" / "1 Apr 2026 – 31 Mar 2027" */
    public function periodLabel(): string
    {
        $from = $this->effective_from->year <= 2000 ? 'From the start' : $this->effective_from->format('j M Y');

        return $this->effective_to ? $from . ' – ' . $this->effective_to->format('j M Y') : $from . ' onwards';
    }
}
