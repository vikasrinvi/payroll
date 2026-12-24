<?php

namespace App\Reports\Datasets;

use App\Models\SalaryHead;
use App\Reports\ReportDataset;
use App\Support\PayrollConstants;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Month-wise salary of each employee with every salary component as its own
 * column. Base for salary register, payment advice, TDS, LOP, department cost,
 * month-wise cost and similar reports (via filters, conditions and grouping).
 */
class SalaryRegisterDataset extends ReportDataset
{
    private const SECTIONS = [
        'earning' => 'Earnings',
        'deduction' => 'Deductions',
        'contribution' => 'Employer Contributions',
        'provision' => 'Provisions',
    ];

    private ?array $components = null;

    /** Group of the lines already counted inside the earned amounts (leave-day pay, absent / before-joining cut). */
    private const ALREADY_IN_EARNINGS = 'Already in Earnings';

    public function key(): string
    {
        return 'salary_register';
    }

    public function label(): string
    {
        return 'Employee-Wise Monthly Salary Register';
    }

    public function description(): string
    {
        return 'Month-wise salary of every employee: days, earnings, each deduction, employer cost, net pay and transfer status.';
    }

    public function icon(): string
    {
        return 'ti ti-receipt-2';
    }

    public function period(): ?string
    {
        return 'month_range';
    }

    public function filters(): array
    {
        return ['department', 'employee', 'employee_status', 'salary_status', 'pf', 'esic', 'tds'];
    }

    public function defaultSort(): array
    {
        return ['month', 'asc'];
    }

    public function columns(): array
    {
        $columns = ['month' => self::col('Month', 'month', true, 'Salary')]
            + $this->employeeColumns()
            + [
                'working_days' => self::col('Working Days', 'days', false, 'Days'),
                'payable_days' => self::col('Payable Days', 'days', true, 'Days'),
                'salary_days' => self::col('Salary Days', 'days', true, 'Days'),
                'paid_leave_days' => self::col('Paid Leave Days', 'days', false, 'Days'),
                'absent_days' => self::col('Absent Days', 'days', false, 'Days'),
                'lop_days' => self::col('LOP Days', 'days', false, 'Days'),
                'gross_monthly' => self::col('Monthly Salary', 'money', true, 'Salary'),
                'basic_monthly' => self::col('Basic (monthly)', 'money', true, 'Salary'),
                'da_monthly' => self::col('DA (monthly)', 'money', true, 'Salary'),
                'other_monthly' => self::col('Other (monthly)', 'money', true, 'Salary'),
                // The salary lines before the absent / before-joining cut; Earned Gross is what was earned.
                'gross_pay' => self::col('Gross (before days cut)', 'money', false, 'Salary'),
                'earned_gross' => self::col('Earned Gross', 'money', true, 'Salary'),
            ];

        // Monthly rate of each Add head (HRA, Special Allowance, and every head inside Other).
        foreach ($this->monthlyHeads() as $code => $head) {
            $columns[self::headKey($code)] = self::col(self::headLabel($head) . ' (monthly)', 'money', false, 'Monthly salary by head');
        }

        // Earnings: Basic, DA, the heads with their own column and Other as earned this month (as on the paysheet);
        // leave-day pay and the absent / before-joining cut are already inside those, so they sit apart.
        $parts = $this->partLineNames();
        $folded = $this->foldedLineNames();
        foreach ($this->components() as $component) {
            $name = $component['name'];
            if (isset($folded[$name])) {
                $columns[$component['key']] = self::col($name, 'money', false, self::ALREADY_IN_EARNINGS);
            } elseif ($component['type'] === 'earning' && isset($parts[$name])) {
                $columns[$component['key']] = self::col($name . ' (earned)', 'money', false, self::SECTIONS['earning']);
            } else {
                $columns[$component['key']] = self::col($name, 'money', false, self::SECTIONS[$component['type']] ?? 'Other');
            }
        }
        // What Other / Other Expense is made of this month: each head marked "Other" on its own (earned, for Other).
        $otherLine = $this->otherLineName();
        foreach ($this->insideOther() as $name => $into) {
            $columns[self::componentKey($name)] = self::col($name . ($into === $otherLine ? ' (earned)' : ' (in ' . $into . ')'), 'money', false, 'Inside ' . $into);
        }
        // ...and Other's own amount (entered in Salary Master apart from the heads), earned this month.
        $otherHead = SalaryHead::withTrashed()->where('code', SalaryHead::OTHER)->first();
        if ($otherHead) {
            $columns[self::OTHER_OWN_KEY] = self::col(self::headLabel($otherHead) . ' (earned)', 'money', false, 'Inside ' . $otherLine);
        }

        return $columns + [
            // Arrears / incentive (entered by hand or a correction paid back), extra deduction and recovery of an overpayment.
            'arrears' => self::col('Arrears / Incentive', 'money', false, 'Corrections'),
            'extra_deduction' => self::col('Extra Deduction', 'money', false, 'Corrections'),
            'recovery' => self::col('Recovery (overpaid earlier)', 'money', false, 'Corrections'),
            'pf_wage' => self::col('PF Wage', 'money', false, 'Statutory'),
            'pf_deducted' => self::col('PF Deducted', 'yesno', false, 'Statutory'),
            'employee_deductions' => self::col('Employee Deductions', 'money', false, 'Totals'),
            'ctc_deductions' => self::col('CTC Deductions', 'money', false, 'Totals'),
            'employer_cost' => self::col('Employer Contributions', 'money', false, 'Totals'),
            'total_deductions' => self::col('Total Deductions', 'money', true, 'Totals'),
            'round_off' => self::col('Round Off', 'money', false, 'Totals'),
            'net_pay' => self::col('Net Pay', 'money', true, 'Totals'),
            'ctc' => self::col('Cost to Company', 'money', false, 'Totals'),
            'pf_applicable' => self::col('PF', 'yesno', false, 'Statutory'),
            'esic_applicable' => self::col('ESIC', 'yesno', false, 'Statutory'),
            'tds_applicable' => self::col('TDS', 'yesno', false, 'Statutory'),
            'salary_status' => self::col('Status', 'text', true, 'Status'),
            'transferred_on' => self::col('Transferred On', 'date', false, 'Status'),
        ];
    }

    public function rows(array $params): Collection
    {
        $rows = collect();
        $this->eachChunk($this->baseQuery($params), function ($chunk, $items) use ($rows) {
            $this->earnedParts = $this->earnedParts($items);
            foreach ($chunk as $row) {
                $rows->push($this->makeRow($row, $items->get($row->id, collect())));
            }
        });
        $this->earnedParts = [];

        return $rows;
    }

    /** payroll_employee_id => [column key => earned this month] (see earnedParts). */
    private array $earnedParts = [];

    /** Column of Other's own amount (Salary Master "Other", apart from the heads marked "Other"), earned this month. */
    public const OTHER_OWN_KEY = 'c_other_own';

    /**
     * "@other_heads": Other (monthly) and Other (earned), then each head inside Other and Other's own amount, every one
     * as its Salary Master rate next to what it earned this month. Heads come from the Salary Head master.
     */
    public function columnSets(): array
    {
        $columns = $this->columns();
        $lineNames = \App\Models\PayrollComponent::withTrashed()->pluck('name', 'formula');
        $keys = ['other_monthly', self::componentKey($this->otherLineName())];
        foreach (SalaryHead::where('is_other', true)->where('is_system', false)->where('add_deduct', SalaryHead::ADD)
            ->orderBy('sequence')->orderBy('name')->get() as $head) {
            $keys[] = self::headKey($head->code);
            $keys[] = self::componentKey((string) $lineNames->get($head->variable(), $head->name));
        }
        $keys[] = self::headKey(SalaryHead::OTHER);
        $keys[] = self::OTHER_OWN_KEY;

        return ['@other_heads' => array_values(array_filter($keys, function ($key) use ($columns) {
            return isset($columns[$key]);
        }))];
    }

    private ?string $otherLine = null;

    /** Name of the payroll line that pays Other (its formula rule), e.g. "Other". */
    private function otherLineName(): string
    {
        if ($this->otherLine === null) {
            $this->otherLine = (string) (\App\Models\PayrollComponent::withTrashed()->where('formula', SalaryHead::OTHER)->value('name') ?: 'Other');
        }

        return $this->otherLine;
    }

    /**
     * What each salary part earned this month, as on the paysheet and payslip (PayrollEmployee::payslipEarnings):
     * monthly × paid days ÷ month days, plus its share of leave-day pay. Basic, DA, the heads with their own column and
     * Other go to their Earnings column, each head inside Other and Other's own amount to theirs. "Monthly salary by
     * head" and Basic / DA / Other (monthly) keep the Salary Master rate.
     */
    private function earnedParts(Collection $itemsByRow): array
    {
        $ids = $itemsByRow->filter(function (Collection $items) {
            return $items->isNotEmpty();
        })->keys()->all();
        if (! $ids) {
            return [];
        }
        $lineNames = \App\Models\PayrollComponent::withTrashed()->pluck('name', 'formula');
        $earned = [];
        \App\Models\PayrollEmployee::with(['items', 'run.period'])->whereIn('id', $ids)->get()
            ->each(function (\App\Models\PayrollEmployee $salary) use ($lineNames, &$earned) {
                $earnings = $salary->payslipEarnings();
                $earned[$salary->id] = [];
                foreach ($earnings['earned'] as $variable => $amount) {
                    $name = $variable === SalaryHead::OTHER ? $this->otherLineName() : $lineNames->get($variable);
                    if ($name) {
                        $earned[$salary->id][self::componentKey($name)] = round((float) $amount, 2);
                    }
                }
                foreach ($earnings['other_parts'] as $variable => $amount) {
                    $name = $lineNames->get($variable);
                    if ($variable === SalaryHead::OTHER) {
                        $earned[$salary->id][self::OTHER_OWN_KEY] = round((float) $amount, 2);
                    } elseif ($name) {
                        $earned[$salary->id][self::componentKey($name)] = round((float) $amount, 2);
                    }
                }
            });

        return $earned;
    }

    private ?array $partLines = null;

    /** Line names of the salary parts shown as earned: Basic, DA, Other and each Add head not marked "Other". */
    private function partLineNames(): array
    {
        if ($this->partLines === null) {
            $lineNames = \App\Models\PayrollComponent::withTrashed()->pluck('name', 'formula');
            $variables = [SalaryHead::BASIC, SalaryHead::DA, SalaryHead::OTHER];
            foreach (SalaryHead::withTrashed()->where('add_deduct', SalaryHead::ADD)->where('is_other', false)->where('is_system', false)->get() as $head) {
                $variables[] = $head->variable();
            }
            $this->partLines = [];
            foreach ($variables as $variable) {
                $name = $variable === SalaryHead::OTHER ? $this->otherLineName() : $lineNames->get($variable);
                if ($name) {
                    $this->partLines[$name] = $variable;
                }
            }
        }

        return $this->partLines;
    }

    private ?array $foldedLines = null;

    /** Lines already inside the earned amounts: leave-day pay, and the absent / before-joining cut. */
    private function foldedLineNames(): array
    {
        if ($this->foldedLines === null) {
            $this->foldedLines = array_fill_keys(array_merge(['Leave/Attendance Deduction', 'Before Joining Days (Not Payable)'],
                \App\Models\PayrollComponent::withTrashed()->where('formula', 'like', '%leave_day_basis%')->pluck('name')->all()), true);
        }

        return $this->foldedLines;
    }

    /**
     * One query for the salary rows, then their items in batches. Raw rows (not
     * models) keep memory low; no OFFSET paging, so large registers stay fast.
     */
    protected function eachChunk(Builder $query, callable $callback): void
    {
        $query->orderBy('pe.id')->get()->chunk(2000)->each(function ($chunk) use ($callback) {
            $callback($chunk, $this->itemsFor($chunk->pluck('id')->all()));
        });
    }

    protected function baseQuery(array $params)
    {
        // Only the latest revision of each month counts (resolved once, not per row).
        $runIds = DB::table('payroll_runs as r')
            ->join('payroll_periods as p', 'p.id', '=', 'r.payroll_period_id')
            ->whereNull('r.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereBetween('p.period_key', [$params['month_from'], $params['month_to']])
            ->orderBy('r.revision')
            ->get(['r.id', 'r.payroll_period_id'])
            ->keyBy('payroll_period_id')
            ->pluck('id')
            ->all();

        $query = DB::table('payroll_employees as pe')
            ->join('payroll_runs as r', 'r.id', '=', 'pe.payroll_run_id')
            ->join('payroll_periods as p', 'p.id', '=', 'r.payroll_period_id')
            ->join('employees as e', 'e.id', '=', 'pe.employee_id')
            ->leftJoin('departments as d', 'd.id', '=', 'e.department_id')
            ->leftJoin('employee_categories as ec', function ($join) {
                $join->on('ec.id', '=', 'e.employee_category_id')->whereNull('ec.deleted_at');
            })
            ->whereIntegerInRaw('pe.payroll_run_id', $runIds ?: [0])
            ->whereNull('pe.deleted_at')
            ->whereNull('e.deleted_at')
            ->select([
                'pe.*', 'p.period_key',
                'e.serial_no', 'e.employee_code', 'e.name as employee_name', 'e.designation', 'e.uan_number', 'e.pf_member_id',
                'e.pan_number', 'e.esic_ip_number', 'e.bank_name', 'e.bank_account_number', 'e.bank_ifsc',
                'e.joining_date', 'e.status as employee_status_code', 'd.name as department_name',
                'e.payment_mode', 'ec.name as category_name',
            ]);

        // A category user: their category's salaries only.
        \App\Support\CategoryAccess::applyToEmployees($query, 'e');

        $ids = $this->employeeIds($params);
        if ($ids !== null) {
            $query->whereIntegerInRaw('pe.employee_id', $ids ?: [0]);
        }

        if ($params['salary_status'] === 'draft') {
            $query->where('pe.status', '!=', PayrollConstants::PAYROLL_PAID);
        } elseif ($params['salary_status'] === 'transferred') {
            $query->where('pe.status', PayrollConstants::PAYROLL_PAID);
        }

        foreach (['pf' => 'pf_applicable_snapshot', 'esic' => 'esic_applicable_snapshot', 'tds' => 'income_tax_applicable_snapshot'] as $filter => $column) {
            if ($params[$filter] === 'yes') {
                $query->where('pe.' . $column, true);
            } elseif ($params[$filter] === 'no') {
                $query->where('pe.' . $column, false);
            }
        }

        return $query;
    }

    /** payroll_employee_id => collection of item rows (only small metas are decoded). */
    protected function itemsFor(array $payrollEmployeeIds): Collection
    {
        if (! $payrollEmployeeIds) {
            return collect();
        }

        // Meta can hold a whole month of attendance; only pay-treatment is needed (plus the
        // small Employee PF / ESIC meta for their wage), so the database extracts just that.
        return DB::table('payroll_items')
            // Integer ids inlined: binding thousands of placeholders costs more than the query.
            ->whereIntegerInRaw('payroll_employee_id', $payrollEmployeeIds)
            ->whereNull('deleted_at')
            ->select(['payroll_employee_id', 'component_name', 'component_type', 'amount'])
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(meta, '$.pay_treatment')) as treatment")
            ->selectRaw("CASE WHEN component_name IN ('Employee PF', 'Employee ESIC') THEN meta END as meta")
            ->selectRaw("JSON_EXTRACT(meta, '$.manual') IS NOT NULL as is_manual")
            ->selectRaw("JSON_EXTRACT(meta, '$.adjustment_id') IS NOT NULL as is_adjustment")
            ->get()
            ->groupBy('payroll_employee_id');
    }

    protected function makeRow(object $row, Collection $items): array
    {
        $values = [
            'month' => $row->period_key,
            'serial_no' => \App\Models\Employee::serialValue($row->serial_no),
            'employee_code' => $row->employee_code,
            'employee_name' => $row->employee_name,
            'department' => $row->department_name,
            'employee_category' => $row->category_name,
            'designation' => $row->designation,
            'uan_number' => $row->uan_number,
            'pf_member_id' => $row->pf_member_id,
            'pan_number' => $row->pan_number,
            'esic_ip_number' => $row->esic_ip_number,
            'payment_mode' => self::paymentModeLabel($row->payment_mode),
            'bank_group' => \App\Support\BankName::group($row->bank_name, $row->bank_ifsc),
            'bank_name' => $row->bank_name,
            'bank_account_number' => $row->bank_account_number,
            'bank_ifsc' => $row->bank_ifsc,
            'joining_date' => $row->joining_date ? substr($row->joining_date, 0, 10) : null,
            'employee_status' => PayrollConstants::employeeStatusLabel((int) $row->employee_status_code),
            'working_days' => $row->working_days !== null ? (float) $row->working_days : null,
            'payable_days' => $row->payable_days !== null ? (float) $row->payable_days : null,
            // Days of the month the salary is worked on (paid + unpaid), e.g. paid 2 of 30.
            'salary_days' => $row->payable_days !== null ? (float) $row->payable_days + (float) $row->lop_days : null,
            'paid_leave_days' => $row->paid_leave_days !== null ? (float) $row->paid_leave_days : null,
            'absent_days' => $row->absent_days !== null ? (float) $row->absent_days : null,
            'lop_days' => $row->lop_days !== null ? (float) $row->lop_days : null,
        ] + $this->monthlyRates(json_decode((string) $row->rates_snapshot, true) ?: []) + [
            'gross_pay' => (float) $row->gross_pay,
            'total_deductions' => (float) $row->total_deductions,
            'net_pay' => (float) $row->net_pay,
            'round_off' => (float) ($row->round_off ?? 0),
            'pf_applicable' => (bool) $row->pf_applicable_snapshot,
            'esic_applicable' => (bool) $row->esic_applicable_snapshot,
            'tds_applicable' => (bool) $row->income_tax_applicable_snapshot,
            'salary_status' => (int) $row->status === PayrollConstants::PAYROLL_PAID ? 'Transferred' : 'Draft',
            'transferred_on' => $row->settled_at ? substr($row->settled_at, 0, 10) : null,
            // Not a column: which salary row this is (the report shown as a paysheet picks these rows).
            'payroll_row_id' => (int) $row->id,
        ];

        // A head marked "Other" the employee was not paid this month is 0, as in "Monthly salary by head".
        foreach (array_keys($this->insideOther()) as $name) {
            $values[self::componentKey($name)] = 0.0;
        }
        $values[self::OTHER_OWN_KEY] = 0.0;
        $keys = $this->componentKeysByName();
        $employeeDeductions = 0.0;
        $ctcDeductions = 0.0;
        $employerCost = 0.0;
        $companyOnly = 0.0;
        $unpaid = 0.0;

        $arrears = 0.0;
        $extraDeduction = 0.0;
        $recovery = 0.0;
        $pf = 0.0;
        $pfWage = 0.0;
        foreach ($items as $item) {
            $amount = (float) $item->amount;
            // Entered by hand (✎ Adjust / Quick Arrears) or a correction of an earlier transferred month.
            if ($item->is_manual || $item->is_adjustment) {
                if ($item->component_type === 'earning') {
                    $arrears += $amount;
                } elseif ($item->is_adjustment) {
                    $recovery += $amount;
                } else {
                    $extraDeduction += $amount;
                }
            }
            if ($item->component_name === 'Employee PF') {
                $pf += $amount;
                $pfWage = (float) (json_decode((string) $item->meta, true)['pf_wage'] ?? 0);
            }
            // Heads marked "Other" are reported inside Other.
            $key = $keys[$this->otherComponentNames()[$item->component_name] ?? $item->component_name] ?? null;
            if ($key) {
                $values[$key] = ($values[$key] ?? 0) + $amount;
            }
            // ...and also in its own column inside Other, to open up Other (replaced below by what it earned).
            if (isset($this->otherComponentNames()[$item->component_name])) {
                $own = self::componentKey($item->component_name);
                $values[$own] = ($values[$own] ?? 0) + $amount;
            }

            $treatment = $item->treatment ?: ($item->component_type === 'deduction' ? 'employee_deduction' : 'company_cost_only');

            if ($treatment === 'employee_deduction') {
                $employeeDeductions += $amount;
            } elseif ($treatment === 'ctc_deduction') {
                $ctcDeductions += $amount;
            }
            if (in_array($item->component_type, ['contribution', 'provision'], true)) {
                $employerCost += $amount;
                // Recovered from the employee's pay ("CTC deduction") it is not extra company cost.
                if ($treatment !== 'ctc_deduction') {
                    $companyOnly += $amount;
                }
            }
            if (in_array($item->component_name, ['Leave/Attendance Deduction', 'Before Joining Days (Not Payable)'], true)) {
                $unpaid += $amount;
            }
        }

        // Salary parts as earned this month (as on the paysheet), in place of the salary line amounts.
        foreach ($this->earnedParts[$row->id] ?? [] as $key => $amount) {
            $values[$key] = $amount;
        }

        // Unpaid days (before joining / absent) are already out of Earned Gross, so not counted again as
        // deductions: Earned Gross − Total Deductions = Net Pay, as on the Salary Register and payslip.
        $values['total_deductions'] = round($values['total_deductions'] - $unpaid, 2);
        $values['employee_deductions'] = round($employeeDeductions - $unpaid, 2);
        $values['ctc_deductions'] = round($ctcDeductions, 2);
        $values['employer_cost'] = round($employerCost, 2);
        $values['earned_gross'] = round(max(0, $values['gross_pay'] - $unpaid), 2);
        $values['ctc'] = round($values['earned_gross'] + $companyOnly, 2);
        $values['arrears'] = round($arrears, 2);
        $values['extra_deduction'] = round($extraDeduction, 2);
        $values['recovery'] = round($recovery, 2);
        $values['pf_deducted'] = $pf > 0;
        $values['pf_wage'] = $pf > 0 ? round($pfWage, 2) : 0.0;

        return $values;
    }

    private ?array $componentKeys = null;

    private ?array $heads = null;

    private ?array $otherNames = null;

    /** Monthly Salary (the Add heads), Basic, DA and Other (with the heads marked "Other") of the month, and each head on its own. */
    private function monthlyRates(array $rates): array
    {
        if ($this->heads === null) {
            $this->heads = SalaryHead::withTrashed()->get()->keyBy('code')->all();
        }
        $gross = 0.0;
        $other = 0.0;
        // Every head column gets a value (0 when the employee does not have it), so formulas work.
        $byHead = array_fill_keys(array_map([self::class, 'headKey'], array_keys($this->monthlyHeads())), 0.0);
        foreach ($rates as $code => $amount) {
            if (isset($byHead[self::headKey((string) $code)])) {
                $byHead[self::headKey((string) $code)] = round((float) $amount, 2);
            }
            $head = $this->heads[$code] ?? null;
            if ($head && $head->isAdd()) {
                $gross += (float) $amount;
                if ($head->is_other) {
                    $other += (float) $amount;
                }
            }
        }

        return [
            'gross_monthly' => round($gross, 2),
            'basic_monthly' => round((float) ($rates[SalaryHead::BASIC] ?? 0), 2),
            'da_monthly' => round((float) ($rates[SalaryHead::DA] ?? 0), 2),
            'other_monthly' => round($other, 2),
        ] + $byHead;
    }

    private ?array $monthlyHeads = null;

    /** Add heads (other than Basic and DA) in master order: code => head. */
    private function monthlyHeads(): array
    {
        if ($this->monthlyHeads === null) {
            $this->monthlyHeads = SalaryHead::where('add_deduct', SalaryHead::ADD)
                ->whereNotIn('code', [SalaryHead::BASIC, SalaryHead::DA])
                ->orderBy('sequence')->orderBy('name')->get()->keyBy('code')->all();
        }

        return $this->monthlyHeads;
    }

    /** hra -> m_hra */
    public static function headKey(string $code): string
    {
        return 'm_' . $code;
    }

    /** The built-in Other head is the Other amount entered by hand, apart from the heads marked "Other". */
    private static function headLabel(SalaryHead $head): string
    {
        return $head->code === SalaryHead::OTHER ? $head->name . ' (own amount)' : $head->name;
    }

    private ?array $insideOther = null;

    /**
     * Line names of the heads marked "Other" => the line they are shown in: every active head marked "Other" in the
     * Salary Head master (even before anyone is paid it), plus any older one a salary has used.
     */
    private function insideOther(): array
    {
        if ($this->insideOther === null) {
            $grouped = $this->otherComponentNames();
            $lineNames = \App\Models\PayrollComponent::withTrashed()->pluck('name', 'formula');
            $inMaster = SalaryHead::where('is_other', true)->where('is_system', false)->where('is_active', true)->get()
                ->map(function (SalaryHead $head) use ($lineNames) {
                    return $lineNames->get($head->variable());
                })->filter()->values()->all();
            $used = DB::table('payroll_items')->whereNull('deleted_at')
                ->whereIn('component_name', array_keys($grouped) ?: [''])
                ->distinct()->pluck('component_name')->all();
            $used = array_values(array_filter(array_unique(array_merge($inMaster, $used)), function ($name) use ($grouped) {
                return isset($grouped[$name]);
            }));
            $order = DB::table('payroll_components')->whereNull('deleted_at')->pluck('sequence', 'name');
            usort($used, function ($a, $b) use ($order) {
                return [$order->get($a, 9999), $a] <=> [$order->get($b, 9999), $b];
            });
            $this->insideOther = [];
            foreach ($used as $name) {
                $this->insideOther[$name] = $grouped[$name];
            }
        }

        return $this->insideOther;
    }

    /** Line name of a head marked "Other" => Other (Add head) or Other Expense (Deduct head). */
    private function otherComponentNames(): array
    {
        if ($this->otherNames === null) {
            $this->otherNames = SalaryHead::groupedComponentNames();
        }

        return $this->otherNames;
    }

    private function componentKeysByName(): array
    {
        if ($this->componentKeys === null) {
            $this->componentKeys = array_column($this->components(), 'key', 'name');
        }

        return $this->componentKeys;
    }

    /** "Leave/Attendance Deduction" -> c_leave_attendance_deduction */
    public static function componentKey(string $name): string
    {
        return 'c_' . trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::ascii($name))), '_');
    }

    /** Every salary component ever used, as dynamic columns. */
    protected function components(): array
    {
        if ($this->components === null) {
            $order = DB::table('payroll_components')->whereNull('deleted_at')->pluck('sequence', 'name');
            $this->components = DB::table('payroll_items')
                ->whereNull('deleted_at')
                ->select('component_name', 'component_type')
                ->distinct()
                ->get()
                ->map(function ($item) {
                    $item->component_name = $this->otherComponentNames()[$item->component_name] ?? $item->component_name;

                    return $item;
                })
                ->unique('component_name')
                ->sortBy(function ($item) use ($order) {
                    $typeOrder = array_search($item->component_type, array_keys(self::SECTIONS), true);

                    return sprintf('%02d-%05d-%s', $typeOrder === false ? 9 : $typeOrder, $order->get($item->component_name, 9999), $item->component_name);
                })
                ->map(function ($item) {
                    return [
                        'key' => self::componentKey($item->component_name),
                        'name' => $item->component_name,
                        'type' => $item->component_type,
                    ];
                })
                ->values()
                ->all();
        }

        return $this->components;
    }
}
