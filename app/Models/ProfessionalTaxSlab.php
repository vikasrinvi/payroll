<?php

namespace App\Models;

use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Professional Tax slab of a state: a monthly amount for an earned-gross range, by date.
 * A slab with a gender applies only to that gender; when a state has slabs for the
 * employee's gender those are used, otherwise the slabs without a gender.
 */
class ProfessionalTaxSlab extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    protected $fillable = [
        'state', 'gender', 'min_gross', 'max_gross', 'monthly_amount', 'special_month', 'special_amount',
        'effective_from', 'effective_to', 'status',
    ];

    protected $casts = [
        'gender' => 'integer',
        'min_gross' => 'decimal:2',
        'max_gross' => 'decimal:2',
        'monthly_amount' => 'decimal:2',
        'special_month' => 'integer',
        'special_amount' => 'decimal:2',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'status' => 'integer',
    ];

    /** Active slabs of a state in force in the salary month. */
    public static function forMonth(string $state, Carbon $start, Carbon $end): Collection
    {
        return static::where('state', $state)
            ->where('status', PayrollConstants::STATUS_ACTIVE)
            ->whereDate('effective_from', '<=', $end->toDateString())
            ->where(function ($query) use ($start) {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start->toDateString());
            })
            ->orderBy('min_gross')
            ->get();
    }

    /** The slab for this earned gross, or null (no PT). */
    public static function slabFor(Collection $slabs, ?int $gender, float $wage): ?self
    {
        $own = $gender ? $slabs->where('gender', $gender) : collect();
        $pool = $own->isNotEmpty() ? $own : $slabs->whereNull('gender');

        return $pool->first(function (self $slab) use ($wage) {
            return $wage >= (float) $slab->min_gross && ($slab->max_gross === null || $wage <= (float) $slab->max_gross);
        });
    }

    /** Amount for the month (the special month may differ, e.g. ₹300 in February). */
    public function amountFor(Carbon $month): float
    {
        return $this->special_month && (int) $month->month === $this->special_month && $this->special_amount !== null
            ? (float) $this->special_amount
            : (float) $this->monthly_amount;
    }

    public function stateName(): string
    {
        return PayrollConstants::indianStates()[$this->state] ?? $this->state;
    }

    /** "₹10,000.01 – ₹15,000" / "Above ₹40,000" */
    public function rangeLabel(): string
    {
        $min = (float) $this->min_gross;
        if ($this->max_gross === null) {
            return $min > 0 ? 'Above ₹' . number_format(floor($min), 0) : 'Any salary';
        }

        return ($min > 0 ? '₹' . number_format(floor($min), 0) : '₹0') . ' – ₹' . number_format((float) $this->max_gross, 0);
    }

    /** "1 Oct 2026 onwards" / "1 Oct 2026 – 31 Mar 2027" */
    public function periodLabel(): string
    {
        $from = $this->effective_from->format('j M Y');

        return $this->effective_to ? $from . ' – ' . $this->effective_to->format('j M Y') : $from . ' onwards';
    }
}
