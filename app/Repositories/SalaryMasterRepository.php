<?php

namespace App\Repositories;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Models\SalaryHead;
use App\Models\StatutoryPayrollRule;
use App\Support\PayrollConstants;
use App\Support\SalaryStructure;
use App\Support\TableCache;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class SalaryMasterRepository
{
    public const PER_PAGE_OPTIONS = \App\Support\PerPage::OPTIONS;

    /** Sort keys the table header may ask for, mapped to SQL expressions. */
    private const SORTS = [
        'serial' => 'employees.serial_no',
        'name' => 'employees.name',
        'code' => 'employees.employee_code',
        'department' => 'department_name',
        'gross' => 'current_gross',
        'effective_from' => 'current_from',
        'history' => 'salary_rates_count',
    ];

    /**
     * One page of employees for the Salary Master table. Search, filters, sorting
     * and paging all run in the database, so only the visible page is loaded.
     */
    public function tablePage(array $filters): LengthAwarePaginator
    {
        $filters = $this->normalizeFilters($filters);

        $query = Employee::query()
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->select('employees.*', 'departments.name as department_name')
            ->selectRaw($this->currentGrossSql() . ' as current_gross')
            ->selectSub(EmployeeSalaryRate::selectRaw('MAX(effective_from)')->whereColumn('employee_salary_rates.employee_id', 'employees.id'), 'current_from')
            ->withCount('salaryRates')
            ->with(['department', 'salaryRates' => function ($rates) {
                $rates->with('head')->orderByDesc('effective_from');
            }]);

        if ($filters['search'] !== '') {
            $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']) . '%';
            $query->where(function ($search) use ($term) {
                $search->where('employees.name', 'like', $term)
                    ->orWhere('employees.employee_code', 'like', $term)
                    ->orWhere('employees.email', 'like', $term)
                    ->orWhere('employees.designation', 'like', $term)
                    ->orWhere('employees.uan_number', 'like', $term)
                    ->orWhere('employees.pf_member_id', 'like', $term)
                    ->orWhere('departments.name', 'like', $term);
            });
        }

        // Each filter can have several options picked; none picked = no limit.
        if ($filters['department']) {
            $query->whereIn('employees.department_id', $filters['department']);
        }
        \App\Support\CategoryFilter::apply($query, $filters['category']);

        $statuses = [];
        if (in_array('working', $filters['status'], true)) {
            $statuses = array_merge($statuses, PayrollConstants::workingEmployeeStatuses());
        }
        if (in_array('separated', $filters['status'], true)) {
            $statuses[] = PayrollConstants::EMPLOYEE_SEPARATED;
        }
        if ($statuses) {
            $query->whereIn('employees.status', $statuses);
        }

        // "Salary set" and "not set" together means everyone.
        if ($filters['salary'] === ['set']) {
            $query->whereHas('salaryRates');
        } elseif ($filters['salary'] === ['missing']) {
            $query->whereDoesntHave('salaryRates');
        }
        $sortColumn = self::SORTS[$filters['sort']];
        // Employees without salary always go last, whatever the direction.
        if (in_array($filters['sort'], ['serial', 'gross', 'effective_from'], true)) {
            $query->orderByRaw($sortColumn . ' IS NULL');
        }
        $query->orderBy($sortColumn, $filters['dir'])->orderBy('employees.id');

        return $query->paginate($filters['per_page'], ['*'], 'page', $filters['page'])
            ->appends(array_filter($filters, function ($value, $key) {
                return $key !== 'page' && $value !== '' && $value !== null && $value !== [];
            }, ARRAY_FILTER_USE_BOTH));
    }

    /** Gross in force today (Add heads; "% of Basic" worked on today's Basic), for sorting in SQL. */
    private function currentGrossSql(): string
    {
        $today = Carbon::today()->toDateString();
        $inForce = function (string $alias) use ($today) {
            return "$alias.deleted_at IS NULL AND $alias.effective_from <= '$today' AND ($alias.effective_to IS NULL OR $alias.effective_to >= '$today')";
        };
        $basic = 'SELECT b.amount FROM employee_salary_rates b JOIN salary_heads bh ON bh.id = b.salary_head_id'
            . " WHERE b.employee_id = r.employee_id AND bh.code = '" . SalaryHead::BASIC . "' AND " . $inForce('b')
            . ' ORDER BY b.effective_from DESC LIMIT 1';

        return '(SELECT SUM(COALESCE(r.amount, COALESCE((' . $basic . '), 0) * r.rate / 100))'
            . ' FROM employee_salary_rates r JOIN salary_heads h ON h.id = r.salary_head_id'
            . ' WHERE r.employee_id = employees.id AND h.add_deduct = ' . SalaryHead::ADD . ' AND ' . $inForce('r') . ')';
    }

    /** Rendered table body + pager, served from cache when the same view was asked for before. */
    public function tableHtml(array $filters, bool $canManage = false): string
    {
        $filters = $this->normalizeFilters($filters);

        // The templates' change time is part of the key: an updated template never serves old cached HTML.
        $template = max(array_map('filemtime', [
            resource_path('views/salary-master/partials/table.blade.php'),
            resource_path('views/salary-master/partials/history-tables.blade.php'),
        ]));

        // Whether the user may change salaries is part of the key: the buttons differ.
        return TableCache::remember('salary-master', $filters + ['template' => $template, 'day' => Carbon::today()->toDateString(), 'manage' => $canManage], function () use ($filters, $canManage) {
            $employees = $this->tablePage($filters);

            return view('salary-master.partials.table', [
                'employees' => $employees,
                'salaryRows' => $this->tableRows($employees),
                'filters' => $filters,
                'canManage' => $canManage,
            ])->render();
        });
    }

    /**
     * Per employee id on the page: the salary in force today (else the latest one), and the history shown when the
     * row is opened (null when the employee has no salary yet).
     */
    public function tableRows($employees): array
    {
        $today = Carbon::today();
        $rows = [];
        foreach ($employees as $employee) {
            $rates = $employee->salaryRates;
            $latest = $rates->isNotEmpty() ? $rates->max('effective_from') : null;
            $rows[$employee->id] = [
                'current' => \App\Support\SalaryStructure::fromRows($employee, $rates, $today, $today)
                    ?: ($latest ? \App\Support\SalaryStructure::fromRows($employee, $rates, $latest, $latest) : null),
                'history' => $rates->isNotEmpty() ? $this->historyFor($employee, $rates) : null,
            ];
        }

        return $rows;
    }

    public function normalizeFilters(array $input): array
    {
        $sort = $input['sort'] ?? 'serial';

        return [
            'search' => trim((string) ($input['search'] ?? '')),
            'department' => array_values(array_unique(array_filter(array_map('intval', (array) ($input['department'] ?? []))))),
            // Not sent at all (first visit) = the default category (Office Staff); sent but nothing picked = everyone.
            'category' => array_key_exists('category', $input)
                ? $this->picked($input['category'], array_map('strval', array_keys(\App\Support\CategoryFilter::options())))
                : \App\Support\CategoryFilter::defaultKeys(),
            // Not sent at all (first visit) = working employees; sent but nothing picked = everyone.
            'status' => array_key_exists('status', $input) ? $this->picked($input['status'], ['working', 'separated']) : ['working'],
            'salary' => $this->picked($input['salary'] ?? [], ['set', 'missing']),
            'sort' => array_key_exists($sort, self::SORTS) ? $sort : 'serial',
            'dir' => strtolower($input['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            'per_page' => \App\Support\PerPage::resolve($input['per_page'] ?? null),
            'page' => max(1, (int) ($input['page'] ?? 1)),
        ];
    }

    /**
     * The allowed options picked in a multi-select filter (a single value works too).
     *
     * @param  string|string[]|null  $value
     */
    private function picked($value, array $allowed): array
    {
        return array_values(array_intersect($allowed, array_map('strval', (array) $value)));
    }

    public function departmentOptions(): array
    {
        return Department::orderBy('name')->pluck('name', 'id')->toArray();
    }

    public function employeeOptions(): array
    {
        return Employee::orderBySerial()
            ->get()
            ->mapWithKeys(function (Employee $employee) {
                $suffix = $employee->status === PayrollConstants::EMPLOYEE_SEPARATED ? ' (Separated)' : '';

                return [$employee->id => $employee->employee_code . ' - ' . $employee->name . $suffix];
            })
            ->toArray();
    }

    /**
     * Quick Salary sheet: every working employee with the salary in force today (or the last one),
     * as head id => ['value' => amount or %, 'type' => 'amount'|'percent'].
     */
    public function quickSheet(): array
    {
        $heads = $this->formHeads();
        $employees = Employee::with(['department', 'category', 'salaryRates.head'])
            ->whereIn('status', PayrollConstants::workingEmployeeStatuses())
            ->orderBySerial()
            ->get();
        $today = Carbon::today();
        // PF / ESIC of today's salary structure (full month): the employee's PF type and today's ESIC rule.
        $rules = StatutoryPayrollRule::with('wageBasis')->get()->keyBy('id');
        $defaultPf = StatutoryPayrollRule::defaultPfRule();
        $esicRule = $this->currentStatutoryRule('esic');
        $ruleData = function (?StatutoryPayrollRule $rule, bool $on) {
            if (! $rule || ! $on) {
                return ['on' => false];
            }

            return [
                'on' => true,
                'rate' => (float) $rule->employee_rate,
                'ceiling' => (float) $rule->wage_ceiling,
                'parts' => optional($rule->wageBasis)->parts ?: (\App\Models\WageBasis::BUILT_IN[$rule->wage_basis] ?? ['gross']),
                'label' => $rule->rule_type === 'pf' ? $rule->pfLabel() : $rule->name,
            ];
        };
        if ($esicRule) {
            $esicRule->load('wageBasis');
        }

        $rows = $employees->map(function (Employee $employee) use ($today, $rules, $defaultPf, $ruleData, $esicRule, $heads) {
            $rates = $employee->salaryRates;
            $salary = SalaryStructure::fromRows($employee, $rates, $today, $today)
                ?: ($rates->isNotEmpty() ? SalaryStructure::fromRows($employee, $rates, $rates->max('effective_from'), $rates->max('effective_from')) : null);
            $cells = [];
            foreach ($salary ? $salary->rates : [] as $rate) {
                $cells[$rate->salary_head_id] = $rate->rate !== null
                    ? ['value' => (float) $rate->rate, 'type' => 'percent']
                    : ['value' => (float) $rate->amount, 'type' => 'amount'];
            }

            // As in salary: the employee's PF / ESIC unless their Employee Category has it switched off.
            $pfOn = (bool) $employee->pf_applicable && $employee->categoryAllows('pf_applicable');
            $esicOn = (bool) $employee->esic_applicable && $employee->categoryAllows('esic_applicable');
            $esic = $ruleData($esicRule, $esicOn);
            if ($esic['on']) {
                $esic['covered'] = SalaryStructure::esicStaysCovered($employee, $today, $esic['parts'], $esic['ceiling'], $rates);
            }

            return [
                'employee' => $employee, 'cells' => $cells, 'gross' => $salary ? $salary->gross_monthly : 0.0,
                // Heads for other Employee Categories only: not this employee's (shown locked).
                'other_heads' => $heads->reject(function ($head) use ($employee) {
                    return $head->appliesToCategory($employee->employee_category_id);
                })->pluck('id')->all(),
                'pf' => $ruleData($pfOn ? ($rules->get($employee->pf_rule_id) ?: $defaultPf) : null, $pfOn),
                'esic' => $esic,
            ];
        });

        return [
            'heads' => $heads,
            'rows' => $rows,
            // The filter above the table: the categories of the master, plus "none" for employees without a live one.
            'categories' => \App\Support\CategoryFilter::options(),
        ];
    }

    /** Heads in the Add Salary form: Add heads first, then Deduct heads, each by sequence. */
    public function formHeads()
    {
        return SalaryHead::active()->sortBy(function (SalaryHead $head) {
            return [$head->add_deduct, $head->sequence, $head->name];
        })->values();
    }

    /** What the Add Salary form pre-fills when an employee is picked: the salary in force (or the last one). */
    public function latestSalaryFor(Employee $employee): array
    {
        $salary = SalaryStructure::at($employee, Carbon::today()) ?: SalaryStructure::latest($employee);
        $esicRule = $this->currentStatutoryRule('esic');

        // Heads for other Employee Categories only: the form leaves them out for this employee.
        $otherHeads = $this->formHeads()->reject(function (SalaryHead $head) use ($employee) {
            return $head->appliesToCategory($employee->employee_category_id);
        })->pluck('id')->values()->all();

        return [
            'other_heads' => $otherHeads,
            'employee' => [
                'esic_covered' => $esicRule && SalaryStructure::esicStaysCovered($employee, Carbon::today(),
                    optional($esicRule->wageBasis)->parts ?: (\App\Models\WageBasis::BUILT_IN[$esicRule->wage_basis] ?? ['gross']), (float) $esicRule->wage_ceiling),
                'id' => $employee->id,
                'name' => $employee->name,
                'code' => $employee->employee_code,
                'joining_date' => optional($employee->joining_date)->format('Y-m-d'),
                'joining_label' => optional($employee->joining_date)->format('d M Y'),
                'pf_applicable' => $employee->pf_rule_id ? 1 : 0,
                'pf_rule_id' => $employee->pf_rule_id,
                'esic_applicable' => $employee->esic_applicable ? 1 : 0,
                'income_tax_applicable' => $employee->income_tax_applicable ? 1 : 0,
            ],
            'salary' => $salary ? [
                'effective_from_label' => $salary->effective_from->format('d M Y'),
                'gross_monthly' => $salary->gross_monthly,
                // head id => [amount, rate]
                'rates' => $salary->rates->mapWithKeys(function (EmployeeSalaryRate $rate) {
                    return [$rate->salary_head_id => [
                        'amount' => $rate->amount !== null ? (float) $rate->amount : null,
                        'rate' => $rate->rate !== null ? (float) $rate->rate : null,
                        'label' => $rate->label(),
                        'since' => $rate->effective_from->format('d M Y'),
                    ]];
                })->all(),
            ] : null,
        ];
    }

    /**
     * Salary history of one employee for the two history tables, Current first, then Upcoming
     * (nearest first), then the ended ones (latest first):
     *  - changes: the whole salary after each change, as [SalaryStructure, state, badge colour]
     *  - rates: every head's rows, as [EmployeeSalaryRate, state, badge colour]
     *  - heads: the heads used, Add heads first (columns of the changes table)
     *
     * @param  \Illuminate\Support\Collection|null  $rates  the employee's rate rows with their head (loaded when null)
     */
    public function historyFor(Employee $employee, $rates = null): array
    {
        $rates = $rates ?? $employee->salaryRates()->with('head')->get();
        $today = Carbon::today();
        $state = function (Carbon $from, ?Carbon $to) use ($today) {
            if ($from->gt($today)) {
                return ['Upcoming', 'info', 1];
            }

            return ! $to || $to->gte($today) ? ['Current', 'success', 0] : ['Previous', 'secondary', 2];
        };
        // Current, Upcoming (soonest first), Previous (latest first); $tie keeps heads in their order.
        $order = function (array $entry, Carbon $from, string $tie = '') {
            $date = (int) $from->format('Ymd');

            return sprintf('%d-%08d-%s', $entry[2], $entry[2] === 1 ? $date : 99999999 - $date, $tie);
        };

        $changes = SalaryStructure::timeline($employee, $rates)->map(function (SalaryStructure $salary) use ($state) {
            return array_merge([$salary], $state($salary->effective_from, $salary->effective_to));
        })->sortBy(function (array $entry) use ($order) {
            return $order(array_slice($entry, 1), $entry[0]->effective_from);
        })->values();

        $rows = $rates->map(function (EmployeeSalaryRate $rate) use ($state) {
            return array_merge([$rate], $state($rate->effective_from, $rate->effective_to));
        })->sortBy(function (array $entry) use ($order) {
            $head = $entry[0]->head;

            return $order(array_slice($entry, 1), $entry[0]->effective_from, sprintf('%d-%05d', $head->add_deduct, $head->sequence));
        })->values();

        $heads = $rates->pluck('head')->unique('id')->sortBy(function (SalaryHead $head) {
            return sprintf('%d-%05d', $head->add_deduct, $head->sequence);
        })->values();

        return ['changes' => $changes, 'rates' => $rows, 'heads' => $heads];
    }

    public function currentStatutoryRule(string $type): ?StatutoryPayrollRule
    {
        return StatutoryPayrollRule::where('rule_type', $type)
            ->where('status', PayrollConstants::STATUS_ACTIVE)
            ->whereDate('effective_from', '<=', today()->toDateString())
            ->where(function ($query) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', today()->toDateString());
            })
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Saves the Add Salary form. Each head from its own date (or the form's Effective From). Only heads
     * whose amount / rate changes get a new row: the running row of that head closes the day before (or
     * is corrected when it starts the same day). A head left blank or 0 stops from that date.
     *
     * @param  array  $rates  head id => ['value' => …, 'type' => 'amount'|'percent', 'from' => date|null]
     */
    /** For Quick Salary save: active heads and the employees of the changed rows, both by id. */
    public function quickSaveLookups(array $employeeIds): array
    {
        return [
            'heads' => SalaryHead::where('is_active', true)->get()->keyBy('id'),
            'employees' => Employee::whereIn('id', array_map('intval', $employeeIds))->get()->keyBy('id'),
        ];
    }

    /** Basic of the employee's salary on $from (else their latest salary), or null. */
    public function basicMonthlyOn(\App\Models\Employee $employee, Carbon $from): ?float
    {
        $structure = \App\Support\SalaryStructure::at($employee, $from) ?: \App\Support\SalaryStructure::latest($employee);

        return $structure ? (float) $structure->basic_monthly : null;
    }

    /**
     * Quick Salary: every checked row in one transaction (one commit, quick on a slow disk).
     *
     * @param  array  $rows  employee id => [from (Carbon), rates]
     */
    public function saveMany(array $rows): void
    {
        DB::transaction(function () use ($rows) {
            foreach ($rows as $employeeId => [$from, $rates]) {
                $this->saveSalary($employeeId, $from->toDateString(), $rates);
            }
        });
    }

    public function saveSalary(int $employeeId, ?string $from, array $rates, ?bool $incomeTax = null): void
    {
        $from = $from ? Carbon::parse($from)->startOfDay() : null;

        DB::transaction(function () use ($employeeId, $from, $rates, $incomeTax) {
            $employee = Employee::findOrFail($employeeId);
            if ($incomeTax !== null) {
                $employee->update(['income_tax_applicable' => $incomeTax]);
            }

            foreach (SalaryHead::whereIn('id', array_keys($rates))->get() as $head) {
                $input = $rates[$head->id] ?? [];
                $value = isset($input['value']) && $input['value'] !== '' ? round((float) $input['value'], 3) : null;
                $percent = ($input['type'] ?? 'amount') === 'percent' && $head->code !== SalaryHead::BASIC;
                $new = $value !== null && $value > 0
                    ? ['amount' => $percent ? null : round($value, 2), 'rate' => $percent ? $value : null]
                    : null;
                $headFrom = ! empty($input['from']) ? Carbon::parse($input['from'])->startOfDay() : $from;
                // No date at all: the head did not change (the form checks that).
                if ($headFrom) {
                    $this->setHeadFrom($employeeId, $head, $headFrom, $new);
                }
            }
        });

        TableCache::bump('salary-master');
        TableCache::touch('reports');
    }

    /** One head of one employee from $from: null = stops (not used) from that day. */
    private function setHeadFrom(int $employeeId, SalaryHead $head, Carbon $from, ?array $new): void
    {
        $runningTo = null;
        $rows = EmployeeSalaryRate::where('employee_id', $employeeId)->where('salary_head_id', $head->id)->orderBy('effective_from')->get();
        $current = $rows->filter(function (EmployeeSalaryRate $rate) use ($from) {
            return $rate->effective_from->lte($from) && ($rate->effective_to === null || $rate->effective_to->gte($from));
        })->last();
        $next = $rows->first(function (EmployeeSalaryRate $rate) use ($from) {
            return $rate->effective_from->gt($from);
        });

        if ($current) {
            $same = $new && (float) $current->amount === (float) $new['amount'] && (float) $current->rate === (float) $new['rate']
                && ($current->amount === null) === ($new['amount'] === null);
            if ($same) {
                return;
            }
            if ($current->effective_from->eq($from)) {
                // Same start date: a correction of that row.
                $new ? $current->update($new) : $current->delete();

                return;
            }
            $runningTo = $current->effective_to;
            $current->update(['effective_to' => $from->copy()->subDay()->toDateString()]);
        }

        if ($new) {
            EmployeeSalaryRate::create($new + [
                'employee_id' => $employeeId,
                'salary_head_id' => $head->id,
                'effective_from' => $from->toDateString(),
                // A later change already saved keeps its place; otherwise it ends when the closed row ended.
                'effective_to' => $next ? $next->effective_from->copy()->subDay()->toDateString() : optional($runningTo)->toDateString(),
            ]);
        }
    }

    /** Correction of one rate row (Salary Master history → pencil). */
    public function updateRate(EmployeeSalaryRate $rate, array $data): void
    {
        $percent = $data['rate_type'] === 'percent' && $rate->head->code !== SalaryHead::BASIC;
        $rate->update([
            'amount' => $percent ? null : round((float) $data['value'], 2),
            'rate' => $percent ? round((float) $data['value'], 3) : null,
            'effective_from' => $data['effective_from'],
            'effective_to' => ($data['effective_to'] ?? null) ?: null,
        ]);
        TableCache::bump('salary-master');
        TableCache::touch('reports');
    }

    public function deleteRate(EmployeeSalaryRate $rate): void
    {
        $rate->delete();
        TableCache::bump('salary-master');
        TableCache::touch('reports');
    }
}
