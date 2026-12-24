<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Models\SalaryHead;
use App\Models\StatutoryPayrollRule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * An employee's salary for a period, put together from the rate master: for every head the
 * row in force (the latest one starting by the period end), with "% of Basic" rates turned
 * into amounts. Payroll, reports and settlement read it like the old salary record:
 * basic_monthly, da_monthly, other_monthly, gross_monthly, pf_applicable…
 *
 * @property-read float $basic_monthly
 * @property-read float $da_monthly
 * @property-read float $other_monthly
 * @property-read float $loan_amount_monthly
 * @property-read float $other_expense_monthly
 * @property-read float $tds_monthly
 * @property-read float $gross_monthly
 * @property-read bool $pf_applicable
 * @property-read int|null $pf_rule_id
 * @property-read bool $esic_applicable
 * @property-read bool $income_tax_applicable
 */
class SalaryStructure
{
    private const COLUMNS = [
        'basic_monthly' => SalaryHead::BASIC,
        'da_monthly' => SalaryHead::DA,
        'other_monthly' => SalaryHead::OTHER,
        'loan_amount_monthly' => SalaryHead::LOAN_AMOUNT,
        'other_expense_monthly' => SalaryHead::OTHER_EXPENSE,
        'tds_monthly' => SalaryHead::FIXED_TDS,
    ];

    /** @var Employee */
    public $employee;

    /** @var Collection head code => EmployeeSalaryRate (with head) */
    public $rates;

    /** @var array head code => monthly amount */
    public $amounts = [];

    /** @var Carbon|null the latest change among the rows */
    public $effective_from;

    /** @var Carbon|null set on a timeline entry: the day before the next change */
    public $effective_to;

    private function __construct(Employee $employee, Collection $rates)
    {
        $this->employee = $employee;
        $this->rates = $rates->sortBy(function (EmployeeSalaryRate $rate) {
            return [$rate->head->sequence, $rate->head->name];
        });
        $basicRow = $rates->get(SalaryHead::BASIC);
        $basic = $basicRow ? round((float) $basicRow->amount, 2) : 0.0;
        foreach ($this->rates as $code => $rate) {
            $this->amounts[$code] = $rate->rate !== null && $code !== SalaryHead::BASIC
                ? round($basic * (float) $rate->rate / 100, 2)
                : round((float) $rate->amount, 2);
        }
        $this->effective_from = $rates->max('effective_from');
    }

    /** Salary in force in the period (null when the employee has no rate in it). */
    public static function forPeriod(Employee $employee, Carbon $start, Carbon $end): ?self
    {
        $rows = EmployeeSalaryRate::with('head')
            ->where('employee_id', $employee->id)
            ->overlapping($start->toDateString(), $end->toDateString())
            ->get();

        return self::fromRows($employee, $rows, $start, $end);
    }

    public static function at(Employee $employee, Carbon $date): ?self
    {
        return self::forPeriod($employee, $date, $date);
    }

    /** The latest salary the employee has (running, or the last one before leaving). */
    public static function latest(Employee $employee): ?self
    {
        $last = EmployeeSalaryRate::where('employee_id', $employee->id)->max('effective_from');

        return $last ? self::at($employee, Carbon::parse($last)) : null;
    }

    /**
     * From rows already loaded (reports pass all rows of the employee). Like one salary entry
     * per change: the salary is the one in force on the period's last change (a new rate, or a
     * head stopped), so a head stopped in the month is no longer counted in it.
     */
    public static function fromRows(Employee $employee, Collection $rows, Carbon $start, Carbon $end): ?self
    {
        $start = $start->copy()->startOfDay();
        $end = $end->copy()->startOfDay();
        // An inactive or removed head, or one for other Employee Categories only, is not part of this salary
        // (its rows stay in the history).
        $rows = $rows->filter(function (EmployeeSalaryRate $rate) use ($start, $end, $employee) {
            return $rate->head->is_active && ! $rate->head->trashed() && $rate->head->appliesToCategory($employee->employee_category_id)
                && $rate->effective_from->lte($end) && ($rate->effective_to === null || $rate->effective_to->gte($start));
        });
        if ($rows->isEmpty()) {
            return null;
        }

        $inForceOn = function (Carbon $day) use ($rows) {
            return $rows->filter(function (EmployeeSalaryRate $rate) use ($day) {
                return $rate->effective_from->lte($day) && ($rate->effective_to === null || $rate->effective_to->gte($day));
            });
        };
        $lastFrom = $rows->max('effective_from')->copy();
        $lastChange = $rows->reduce(function (Carbon $latest, EmployeeSalaryRate $rate) use ($end) {
            $stopped = $rate->effective_to && $rate->effective_to->lt($end) ? $rate->effective_to->copy()->addDay() : null;

            return $stopped && $stopped->gt($latest) ? $stopped : $latest;
        }, $lastFrom->lt($start) ? $start->copy() : $lastFrom);
        // Everything stopped in the period: the salary it had before stopping.
        $picked = $inForceOn($lastChange);
        if ($picked->isEmpty()) {
            $picked = $inForceOn($lastFrom);
        }

        return new self($employee, $picked->keyBy(function (EmployeeSalaryRate $rate) {
            return $rate->head->code;
        }));
    }

    /**
     * The employee's salary after every change (a new rate or a head stopped), oldest first,
     * like the old one-entry-per-change salary history. $rows: all rate rows of the employee.
     *
     * @return Collection of SalaryStructure
     */
    public static function timeline(Employee $employee, Collection $rows): Collection
    {
        $days = $rows->flatMap(function (EmployeeSalaryRate $rate) {
            return array_filter([$rate->effective_from->toDateString(), $rate->effective_to ? $rate->effective_to->copy()->addDay()->toDateString() : null]);
        })->unique()->sort()->values();

        $previous = null;
        $timeline = $days->map(function (string $day) use ($employee, $rows, &$previous) {
            $date = Carbon::parse($day);
            $salary = self::fromRows($employee, $rows, $date, $date);
            // Nothing in force that day (salary ended), or the same amounts as before: not a change.
            if (! $salary || ! $salary->effective_from->lte($date) || $salary->amounts === $previous) {
                return null;
            }
            $previous = $salary->amounts;
            $salary->effective_from = $date;

            return $salary;
        })->filter()->values();

        // Each entry runs until the next change; the last one until its rows end (null = running).
        foreach ($timeline as $index => $salary) {
            $next = $timeline[$index + 1] ?? null;
            $salary->effective_to = $next
                ? $next->effective_from->copy()->subDay()
                : ($salary->rates->contains(function (EmployeeSalaryRate $rate) {
                    return $rate->effective_to === null;
                }) ? null : $salary->rates->max('effective_to'));
        }

        return $timeline;
    }

    public function amount(string $code): float
    {
        return (float) ($this->amounts[$code] ?? 0);
    }

    /** Gross is never stored: the total of the Add heads. */
    public function gross(): float
    {
        return round($this->rates->filter(function (EmployeeSalaryRate $rate) {
            return $rate->head->isAdd();
        })->keys()->sum(function ($code) {
            return $this->amount($code);
        }), 2);
    }

    /** Formula variable => monthly amount for every head (0 for heads this salary does not have). */
    public function variables(): array
    {
        return SalaryHead::withoutGlobalScope(SalaryHead::scopeName())->orderBy('sequence')->get()->mapWithKeys(function (SalaryHead $head) {
            return [$head->variable() => $this->amount($head->code)];
        })->all();
    }

    /** Salary parts a wage basis can add up (Basic, DA, Other, earning heads, Gross, CTC). */
    public function wageParts(): array
    {
        // CTC = the monthly CTC from Salary Master, or gross when no CTC is entered.
        return [
            'gross' => round((float) $this->gross_monthly, 2), 'basic' => round((float) $this->basic_monthly, 2),
            'da' => round((float) $this->da_monthly, 2), 'other' => round((float) $this->other_monthly, 2),
            'ctc' => round((float) $this->gross_monthly, 2),
        ] + $this->variables();
    }

    /**
     * ESIC contribution periods are 1 Apr – 30 Sep and 1 Oct – 31 Mar. An employee within the wage limit
     * in the first month of the period (or the first month they have a salary in it) stays in ESIC until
     * the period ends, even if the wage goes above the limit in between. False in that first month itself:
     * there is nothing to carry yet, the month's own wage decides.
     *
     * @param  array  $basis  salary parts of the ESIC wage basis
     * @param  Collection|null  $rows  all rate rows of the employee with their head (loaded when null)
     */
    public static function esicStaysCovered(Employee $employee, Carbon $month, array $basis, float $ceiling, ?Collection $rows = null): bool
    {
        if ($ceiling <= 0) {
            return false;
        }
        $month = $month->copy()->startOfMonth()->startOfDay();
        $first = $month->month >= 4 && $month->month <= 9
            ? Carbon::create($month->year, 4, 1)
            : Carbon::create($month->month >= 10 ? $month->year : $month->year - 1, 10, 1);
        if ($employee->joining_date && $employee->joining_date->gt($first)) {
            $first = $employee->joining_date->copy()->startOfMonth()->startOfDay();
        }
        $rows = $rows ?? EmployeeSalaryRate::with('head')->where('employee_id', $employee->id)->get();

        for (; $first->lt($month); $first->addMonth()) {
            $salary = self::fromRows($employee, $rows, $first, $first->copy()->endOfMonth());
            if ($salary) {
                $parts = $salary->wageParts();
                $wage = array_intersect($basis, ['gross', 'ctc']) ? $parts['gross'] : array_sum(array_intersect_key($parts, array_flip($basis)));

                return round($wage, 2) <= $ceiling;
            }
        }

        return false;
    }

    /**
     * Amounts as reports show them: Basic, DA, each Add head with its own column (head_<code>),
     * Other with every Add head marked "Other" in it, and Other Expense with the Deduct ones.
     */
    public function reportParts(): array
    {
        $parts = ['basic' => $this->amount(SalaryHead::BASIC), 'da' => $this->amount(SalaryHead::DA)];
        $other = 0.0;
        foreach ($this->rates as $code => $rate) {
            if (! $rate->head->isAdd() || in_array($code, [SalaryHead::BASIC, SalaryHead::DA], true)) {
                continue;
            }
            if ($rate->head->is_other) {
                $other += $this->amount($code);
            } else {
                $parts[$rate->head->variable()] = $this->amount($code);
            }
        }

        // Deduct heads marked "Other" go with Other Expense.
        $otherExpense = $this->amount(SalaryHead::OTHER_EXPENSE);
        foreach ($this->rates as $code => $rate) {
            if (! $rate->head->isAdd() && $rate->head->is_other && ! $rate->head->is_system) {
                $otherExpense += $this->amount($code);
            }
        }

        return $parts + ['other' => round($other, 2), 'other_expense' => round($otherExpense, 2)];
    }

    /** Each Add head marked "Other" on its own (head variable => monthly amount): what Other is made of. */
    public function otherParts(): array
    {
        $parts = [];
        foreach ($this->rates as $code => $rate) {
            if ($rate->head->isAdd() && $rate->head->is_other) {
                $parts[$rate->head->variable()] = $this->amount($code);
            }
        }

        return $parts;
    }

    /** head code => monthly amount, kept with each payroll row. */
    public function snapshot(): array
    {
        return array_filter($this->amounts, function ($amount, $code) {
            return $amount != 0 || $code === SalaryHead::BASIC;
        }, ARRAY_FILTER_USE_BOTH);
    }

    public function __get(string $name)
    {
        if (isset(self::COLUMNS[$name])) {
            return $this->amount(self::COLUMNS[$name]);
        }
        switch ($name) {
            case 'gross_monthly':
                return $this->gross();
            // PF / ESIC: the employee's own choice, unless their Employee Category has it switched off.
            case 'pf_applicable':
                return (bool) $this->employee->pf_applicable && $this->employee->categoryAllows('pf_applicable');
            case 'pf_rule_id':
                return $this->pf_applicable
                    ? ($this->employee->pf_rule_id ?: optional(StatutoryPayrollRule::defaultPfRule())->id)
                    : null;
            case 'esic_applicable':
                return (bool) $this->employee->esic_applicable && $this->employee->categoryAllows('esic_applicable');
            case 'income_tax_applicable':
                return (bool) $this->employee->income_tax_applicable;
        }

        throw new \LogicException("Unknown salary value $name");
    }

    public function __isset(string $name): bool
    {
        return isset(self::COLUMNS[$name]) || in_array($name, ['gross_monthly', 'pf_applicable', 'pf_rule_id', 'esic_applicable', 'income_tax_applicable'], true);
    }
}
