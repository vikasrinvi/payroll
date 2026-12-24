<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Which salary parts a PF / ESIC rule is worked on (Basic + DA, Gross, Total CTC, or any mix). */
class WageBasis extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    protected $table = 'wage_bases';

    protected $fillable = ['code', 'name', 'parts', 'status'];

    protected $casts = [
        'parts' => 'array',
        'status' => 'integer',
    ];

    /** Parts that make up the old built-in codes (used when a rule has no master row). */
    public const BUILT_IN = ['basic_da' => ['basic', 'da'], 'gross' => ['gross'], 'ctc' => ['ctc']];

    public function rules()
    {
        return $this->hasMany(StatutoryPayrollRule::class, 'wage_basis_id');
    }

    public function leavePayRules()
    {
        return $this->hasMany(LeavePayRule::class, 'wage_basis_id');
    }

    /** Salary parts a basis can be made of: part key => label. Gross and CTC are whole totals. */
    public static function partOptions(): array
    {
        $parts = ['basic' => 'Basic', 'da' => 'DA', 'other' => 'Other allowance'];
        foreach (SalaryHead::where('is_system', false)->where('add_deduct', SalaryHead::ADD)->orderBy('sequence')->get() as $head) {
            $parts[$head->variable()] = $head->name;
        }

        return $parts + ['gross' => 'Gross (all earnings)', 'ctc' => 'Total CTC'];
    }

    public static function forSelect(): array
    {
        return static::where('status', 1)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** "Basic + DA + Special Allowance" */
    public function partsLabel(): string
    {
        $options = static::partOptions();

        return implode(' + ', array_map(function ($part) use ($options) {
            return $options[$part] ?? $part;
        }, $this->parts ?: []));
    }
}
