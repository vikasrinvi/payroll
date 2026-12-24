<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Employee category (from the old system: OP, FS, MO…). */
class EmployeeCategory extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    /** Salary switches of a category (all on unless unticked in Employee Categories). */
    public const SWITCHES = [
        'leave_pay_rule' => 'Leave on Leave Pay Rule (e.g. ÷ 26 days)',
        'pf_applicable' => 'PF',
        'esic_applicable' => 'ESIC',
    ];

    protected $fillable = ['code', 'name', 'status', 'leave_pay_rule', 'pf_applicable', 'esic_applicable'];

    protected $casts = ['status' => 'integer', 'leave_pay_rule' => 'boolean', 'pf_applicable' => 'boolean', 'esic_applicable' => 'boolean'];

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }

    /** id => {name, pf, esic} for the employee forms: PF / ESIC are locked to "No" when the category has them off. */
    public static function switchMap(): array
    {
        return static::withTrashed()->get()->mapWithKeys(function (self $row) {
            return [$row->id => ['name' => $row->name, 'pf' => $row->pf_applicable !== false, 'esic' => $row->esic_applicable !== false]];
        })->all();
    }

    public static function forSelect(): array
    {
        // Active first; inactive ones stay listed (marked) so employees who have one keep it.
        // A category user picks only their own category.
        $limit = \App\Support\CategoryAccess::limit();

        return static::when($limit !== null, function ($query) use ($limit) {
            $query->whereKey($limit);
        })->orderByDesc('status')->orderBy('name')->get()->mapWithKeys(function ($row) {
            $label = $row->name === $row->code ? $row->code : $row->name . ' (' . $row->code . ')';

            return [$row->id => $label . ($row->status === \App\Support\PayrollConstants::STATUS_ACTIVE ? '' : ' – inactive')];
        })->all();
    }
}
