<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Salary head master (Basic, DA, HRA, Loan Amount…): every amount of an employee's salary is
 * a head with its own rate history (EmployeeSalaryRate). Add heads make up the gross; Deduct
 * heads are cut from pay. A head marked "Other" is shown inside Other in reports, paysheet and
 * payslip (Salary Master still shows its own name).
 */
class SalaryHead extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\HasEmployeeCategories;

    public const ADD = 1;
    public const DEDUCT = 2;

    /** System heads: payroll works with them by code, so they cannot be deleted. */
    public const BASIC = 'basic';
    public const DA = 'da';
    public const OTHER = 'other';
    public const LOAN_AMOUNT = 'loan_amount';
    public const OTHER_EXPENSE = 'other_expense';
    public const FIXED_TDS = 'tds';

    /** Formula variable of a head added in the master: head_<code> (built-in heads use their code). */
    public const VARIABLE_PREFIX = 'head_';

    protected $fillable = [
        'code',
        'name',
        'add_deduct',
        'is_other',
        'is_system',
        'sequence',
        'is_active',
    ];

    protected $casts = [
        'add_deduct' => 'integer',
        'is_other' => 'boolean',
        'is_system' => 'boolean',
        'sequence' => 'integer',
        'is_active' => 'boolean',
    ];

    public static function addDeductOptions(): array
    {
        return [self::ADD => 'Add', self::DEDUCT => 'Deduct'];
    }

    public function isAdd(): bool
    {
        return $this->add_deduct === self::ADD;
    }

    /** Formula variable that carries this head's monthly amount: basic, da… for system heads, head_hra for others. */
    public function variable(): string
    {
        return $this->is_system ? $this->code : self::VARIABLE_PREFIX . $this->code;
    }

    public function rates()
    {
        return $this->hasMany(EmployeeSalaryRate::class);
    }

    /** Where reports put a head marked "Other": an Add head inside Other, a Deduct head inside Other Expense. */
    public function shownIn(): string
    {
        if (! $this->is_other) {
            return 'Own column';
        }

        return $this->isAdd() ? 'Other' : 'Other Expense';
    }

    /**
     * Payroll line name of every head marked "Other" => the line it is shown in (the Other or the
     * Other Expense rule's name), for payslip, paysheet and reports.
     */
    public static function groupedComponentNames(): array
    {
        $rules = PayrollComponent::withTrashed()->pluck('name', 'formula');
        $into = [self::ADD => $rules->get(self::OTHER, 'Other'), self::DEDUCT => $rules->get(self::OTHER_EXPENSE, 'Other Expense')];

        return static::withTrashed()->where('is_other', true)->where('is_system', false)->get()
            ->mapWithKeys(function (self $head) use ($rules, $into) {
                $name = $rules->get($head->variable());

                return $name ? [$name => $into[$head->add_deduct] ?? $name] : [];
            })->all();
    }

    /** Add heads shown in their own column in reports (not system, not marked "Other"). */
    public static function ownColumns()
    {
        return static::where('is_system', false)->where('is_other', false)->where('add_deduct', self::ADD)
            ->where('is_active', true)->orderBy('sequence')->orderBy('name')->get();
    }

    public static function active()
    {
        return static::where('is_active', true)->orderBy('sequence')->orderBy('name')->get();
    }
}
