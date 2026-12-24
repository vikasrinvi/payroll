<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatutoryPayrollRule extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    // statutory_payroll_rules.rule_type
    public const PF = 'pf';
    public const ESIC = 'esic';

    protected $fillable = [
        'rule_type',
        'name',
        'effective_from',
        'effective_to',
        'wage_basis',
        'wage_basis_id',
        'wage_ceiling',
        'employee_rate',
        'employer_rate',
        'pension_rate',
        'status',
    ];

    protected $casts = [
        'status' => 'integer',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'wage_ceiling' => 'decimal:2',
        'employee_rate' => 'decimal:6',
        'employer_rate' => 'decimal:6',
        'pension_rate' => 'decimal:6',
    ];

    /** Every active PF rule, highest wage ceiling first (what a salary entry can choose from). */
    /** Wage basis master row (which salary parts the rule is worked on). */
    public function wageBasis()
    {
        return $this->belongsTo(WageBasis::class, 'wage_basis_id')->withTrashed();
    }

    protected static function booted()
    {
        // The old code column stays in step with the chosen wage basis.
        static::saving(function (self $rule) {
            if ($rule->isDirty('wage_basis_id') && $rule->wage_basis_id) {
                $rule->wage_basis = optional(WageBasis::withTrashed()->find($rule->wage_basis_id))->code ?: $rule->wage_basis;
            }
        });
    }

    public static function activePfRules()
    {
        return static::where('rule_type', self::PF)
            ->where('status', \App\Support\PayrollConstants::STATUS_ACTIVE)
            ->orderByDesc('wage_ceiling')
            ->orderByDesc('effective_from')
            ->get();
    }

    /** The PF rule a new salary entry starts with: the active rule in force today, else the newest active one. */
    public static function defaultPfRule(): ?self
    {
        $today = now()->toDateString();
        $rules = static::activePfRules();

        return $rules->filter(function (self $rule) use ($today) {
            return $rule->effective_from->toDateString() <= $today
                && (! $rule->effective_to || $rule->effective_to->toDateString() >= $today);
        })->sortByDesc('effective_from')->first() ?: $rules->sortByDesc('effective_from')->first();
    }

    /** e.g. "12% on Basic + DA up to ₹25,000 (max ₹3,000)" or "12% on Total CTC (no limit)" */
    public function pfLabel(): string
    {
        $rate = round((float) $this->employee_rate * 100, 2) . '%';
        $ceiling = (float) $this->wage_ceiling;
        if ($ceiling <= 0) {
            return $rate . ' on ' . $this->wageBasisLabel() . ' (no limit)';
        }

        return $rate . ' on ' . $this->wageBasisLabel() . ' up to ₹' . number_format($ceiling, 0)
            . ' (max ₹' . number_format($ceiling * (float) $this->employee_rate, 0) . ')';
    }

    /** One plain sentence about what the rule does, for the Statutory Rules page and forms. */
    public function plainText(): string
    {
        $employee = round((float) $this->employee_rate * 100, 2) . '%';
        $company = round((float) $this->employer_rate * 100, 2) . '%';
        $ceiling = (float) $this->wage_ceiling;
        if ($this->rule_type === self::ESIC) {
            return 'ESIC is cut when the wage is ₹' . number_format($ceiling, 0) . ' or less at the start of the contribution period (Apr – Sep, Oct – Mar), and then until that period ends: employee ' . $employee . ', company ' . $company . ' of the wage.';
        }
        $on = $ceiling > 0
            ? $this->wageBasisLabel() . ', counting at most ₹' . number_format($ceiling, 0) . ' (employee max ₹' . number_format($ceiling * (float) $this->employee_rate, 0) . ')'
            : $this->wageBasisLabel() . ', with no upper limit';

        return 'PF: employee ' . $employee . ' and company ' . $company . ' of ' . $on . '.';
    }

    public function wageBasisLabel(): string
    {
        if ($this->wageBasis) {
            return $this->wageBasis->name;
        }

        return ['basic_da' => 'Basic + DA', 'ctc' => 'CTC'][$this->wage_basis] ?? 'gross salary';
    }
}
