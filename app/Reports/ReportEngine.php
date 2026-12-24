<?php

namespace App\Reports;

use App\Reports\Datasets\AttendanceSummaryDataset;
use App\Reports\Datasets\BonusPlanDataset;
use App\Reports\Datasets\EmployeeMasterDataset;
use App\Reports\Datasets\EmployeeOverviewDataset;
use App\Reports\Datasets\EsicStatementDataset;
use App\Reports\Datasets\IncrementHistoryDataset;
use App\Reports\Datasets\LeaveBalanceDataset;
use App\Reports\Datasets\LeaveRequestsDataset;
use App\Reports\Datasets\PfChangeDataset;
use App\Reports\Datasets\PfStatementDataset;
use App\Reports\Datasets\SalaryCorrectionsDataset;
use App\Reports\Datasets\SalaryRegisterDataset;
use App\Reports\Datasets\SalaryStructureDataset;
use App\Support\Money;
use App\Support\TableCache;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Runs any report: fetch rows (cached), then search, conditions, grouping,
 * totals, sorting and paging — identical for every dataset, so one screen can
 * produce any payroll report management asks for.
 */
class ReportEngine
{
    public const DATASETS = [
        EmployeeOverviewDataset::class,
        SalaryRegisterDataset::class,
        PfStatementDataset::class,
        PfChangeDataset::class,
        EsicStatementDataset::class,
        SalaryCorrectionsDataset::class,
        SalaryStructureDataset::class,
        IncrementHistoryDataset::class,
        BonusPlanDataset::class,
        AttendanceSummaryDataset::class,
        LeaveRequestsDataset::class,
        LeaveBalanceDataset::class,
        EmployeeMasterDataset::class,
    ];

    public const OPERATORS = [
        'eq' => 'is',
        'neq' => 'is not',
        'gt' => 'more than',
        'gte' => 'at least',
        'lt' => 'less than',
        'lte' => 'at most',
        'contains' => 'contains',
        'not_contains' => 'does not contain',
        'starts' => 'starts with',
        'empty' => 'is empty',
        'not_empty' => 'is not empty',
    ];

    public const PER_PAGE = \App\Support\PerPage::OPTIONS;

    private const ROWS_VERSION = 16;

    /** The one report that can be shown as a paysheet. */
    public const PAYSHEET_DATASET = 'salary_register';

    private ?array $datasets = null;
    private array $rowMemo = [];

    /** @return ReportDataset[] keyed by dataset key */
    public function datasets(): array
    {
        if ($this->datasets === null) {
            $this->datasets = [];
            foreach (self::DATASETS as $class) {
                if ($class === BonusPlanDataset::class && ! config('payroll.payroll_rules.bonus.enabled')) {
                    continue;
                }
                $dataset = app($class);
                $this->datasets[$dataset->key()] = $dataset;
            }
        }

        return $this->datasets;
    }

    public function dataset(string $key): ReportDataset
    {
        $datasets = $this->datasets();

        return $datasets[$key] ?? reset($datasets);
    }

    /** Columns asked for by a set name (ReportDataset::columnSets, e.g. "@other_heads") become the set's columns. */
    private function expandColumnSets(ReportDataset $dataset, array $requested): array
    {
        $sets = null;
        $keys = [];
        foreach ($requested as $key) {
            if (is_string($key) && strpos($key, '@') === 0) {
                $sets = $sets ?? $dataset->columnSets();
                foreach ($sets[$key] ?? [] as $setKey) {
                    $keys[] = $setKey;
                }
            } else {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** Clean, safe parameters (tokens like @last_month resolved, invalid values dropped). */
    public function normalize(array $input): array
    {
        $dataset = $this->dataset((string) ($input['dataset'] ?? ''));
        $columns = $dataset->columns();
        $today = Carbon::today();
        $lastMonth = $today->copy()->subMonthNoOverflow()->format('Y-m');

        $monthFrom = $this->month($this->token($input['month_from'] ?? null), $lastMonth);
        $monthTo = $this->month($this->token($input['month_to'] ?? null), $monthFrom);
        if ($monthFrom > $monthTo) {
            [$monthFrom, $monthTo] = [$monthTo, $monthFrom];
        }
        // At most 5 years in one report.
        $earliest = Carbon::createFromFormat('Y-m', $monthTo)->subMonthsNoOverflow(59)->format('Y-m');
        $monthFrom = max($monthFrom, $earliest);

        $dateFrom = $this->date($this->token($input['date_from'] ?? null), $this->fyStart()->toDateString());
        $dateTo = $this->date($this->token($input['date_to'] ?? null), $today->toDateString());
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $year = (int) $this->token($input['year'] ?? null);
        $sortBy = (string) ($input['sort_by'] ?? '');
        $groupBy = (string) ($input['group_by'] ?? '');
        $formulas = $this->formulas($input['formulas'] ?? [], $columns);
        $formulaKeys = array_flip(array_column($formulas, 'key'));

        return [
            'dataset' => $dataset->key(),
            'month_from' => $monthFrom,
            'month_to' => $monthTo,
            'year' => $year >= 2000 && $year <= 2100 ? $year : (int) $today->year,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'as_on' => $this->date($this->token($input['as_on'] ?? null), $today->toDateString()),
            'departments' => $this->ids($input['departments'] ?? []),
            // Employee Category ids, or "none" (no category / a removed one).
            'categories' => array_values(array_intersect(array_map('strval', array_keys(\App\Support\CategoryFilter::options())), array_map('strval', (array) ($input['categories'] ?? [])))),
            'employees' => $this->ids($input['employees'] ?? []),
            'leave_types' => $this->ids($input['leave_types'] ?? []),
            // These filters can have several options picked (a single value from saved reports works too).
            'employee_status' => $this->employeeStatus($input['employee_status'] ?? ''),
            'salary_status' => $this->onePicked($input['salary_status'] ?? '', ['draft', 'transferred']),
            'salary_state' => $this->onePicked($input['salary_state'] ?? '', ['set', 'missing']),
            'leave_status' => $this->leaveStatuses($input['leave_status'] ?? []),
            'pf' => $this->onePicked($input['pf'] ?? '', ['yes', 'no']),
            'esic' => $this->onePicked($input['esic'] ?? '', ['yes', 'no']),
            'tds' => $this->onePicked($input['tds'] ?? '', ['yes', 'no']),
            'columns' => array_values(array_unique(array_filter($this->expandColumnSets($dataset, (array) ($input['columns'] ?? [])), function ($key) use ($columns, $formulaKeys) {
                return is_string($key) && (isset($columns[$key]) || isset($formulaKeys[$key]));
            }))),
            // On: the columns come in the order they were arranged; off: in the report's natural order.
            'column_order' => in_array((string) ($input['column_order'] ?? '0'), ['1', 'true'], true),
            'formulas' => $formulas,
            'conditions' => $this->conditions($input['conditions'] ?? [], $columns),
            'match' => ($input['match'] ?? 'all') === 'any' ? 'any' : 'all',
            'search' => mb_substr(trim((string) ($input['search'] ?? '')), 0, 100),
            'group_by' => isset($columns[$groupBy]) ? $groupBy : '',
            'mode' => ($input['mode'] ?? 'detail') === 'summary' ? 'summary' : 'detail',
            'sort_by' => $sortBy,
            'sort_dir' => strtolower($input['sort_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            'page' => max(1, (int) ($input['page'] ?? 1)),
            'per_page' => \App\Support\PerPage::resolve($input['per_page'] ?? null),
            'title' => mb_substr(trim((string) ($input['title'] ?? '')), 0, 120),
            // One employee's several rows (e.g. months) sit together and show the employee once. On unless turned off.
            'merge_employee' => ! in_array((string) ($input['merge_employee'] ?? '1'), ['0', 'false', ''], true),
            // Salary Register only: "paysheet" shows it in the Paysheet's layout (every month on one sheet).
            'layout' => $dataset->key() === self::PAYSHEET_DATASET && ($input['layout'] ?? '') === 'paysheet' ? 'paysheet' : 'table',
            // Paysheet layout: a column for every head ("Paysheet details"), as on the Paysheet page.
            'paysheet_details' => in_array((string) ($input['paysheet_details'] ?? '0'), ['1', 'true'], true),
        ];
    }

    /**
     * Full result: selected columns, display lines (rows / group headers /
     * subtotals), grand totals and paging info. $paged = false gives every line (exports).
     */
    public function run(array $params, bool $paged = true): array
    {
        $dataset = $this->dataset($params['dataset']);
        [$formulas, $formulaErrors] = $this->compileFormulas($params['formulas'] ?? [], $dataset->columns());
        $available = $dataset->columns() + array_map(function ($formula) {
            return $formula['column'];
        }, $formulas);
        $selectedKeys = $params['columns'] ?: array_keys(array_filter($available, function ($column) {
            return $column['default'];
        }));
        // Formula columns are always shown: where they were placed, otherwise at the end.
        $selectedKeys = array_values(array_unique(array_merge($selectedKeys, array_keys($formulas))));
        $ordered = ! empty($params['column_order']);
        // Arranged by hand: that order. Otherwise the dataset's natural order (who → days → amounts → status).
        $columns = $ordered
            ? array_intersect_key(array_replace(array_flip($selectedKeys), array_intersect_key($available, array_flip($selectedKeys))), $available)
            : array_intersect_key($available, array_flip($selectedKeys));
        $merging = $params['merge_employee'] && $params['mode'] !== 'summary';
        if ($merging) {
            // Several months per employee: the month tells the rows apart, so it is always shown.
            $addMonth = isset($available['month']) && ! isset($columns['month']) && $params['month_from'] !== $params['month_to'];
            $identity = array_intersect_key($columns, array_flip(ReportDataset::EMPLOYEE_COLUMNS));
            if ($ordered) {
                // Arranged by hand: the month goes right after the employee columns at the start.
                if ($addMonth) {
                    $lead = 0;
                    foreach (array_keys($columns) as $key) {
                        if (! isset($identity[$key])) {
                            break;
                        }
                        $lead++;
                    }
                    $columns = array_slice($columns, 0, $lead, true) + ['month' => $available['month']] + $columns;
                }
            } else {
                if ($addMonth) {
                    $columns = array_intersect_key($available, $columns + ['month' => true]);
                }
                // Employee columns first (they stay fixed while the rest scrolls), then the rest in natural order.
                $columns = $identity + $columns;
            }
        }

        $rows = $this->filteredRows($dataset, $params, $available, $columns, $formulas);
        [$lines, $outputColumns] = $params['group_by']
            ? $this->grouped($rows, $params, $available, $columns, $formulas)
            : [$this->sorted($rows, $params, $available, $dataset)->map(function ($row) {
                return ['kind' => 'row', 'values' => $row];
            })->values(), $columns];

        $totals = $this->sums($rows, array_keys($this->totalled($outputColumns, $formulas)), $formulas);
        if (isset($outputColumns['row_count'])) {
            $totals['row_count'] = $rows->count();
        }

        // Sr. No. counts employees when their rows are merged, otherwise rows.
        $serial = 0;
        $previous = null;
        $lines = $lines->map(function (array $line) use (&$serial, &$previous, $merging) {
            if ($line['kind'] !== 'row') {
                $previous = null;

                return $line;
            }
            $key = $merging ? (string) ($line['values']['employee_code'] ?? '') . '|' . (string) ($line['values']['employee_name'] ?? '') : null;
            if ($key === null || $key === '|' || $key !== $previous) {
                $serial++;
            }
            $previous = $key;
            $line['serial'] = $serial;

            return $line;
        })->values();

        $lineCount = $lines->count();
        $lastPage = max(1, (int) ceil($lineCount / $params['per_page']));
        $page = min($params['page'], $lastPage);
        $shown = $paged ? $lines->slice(($page - 1) * $params['per_page'], $params['per_page'])->values() : $lines;
        if ($merging) {
            $shown = $this->mergeEmployeeCells($shown, $outputColumns);
        }

        return [
            'dataset' => $dataset,
            'params' => $params,
            'columns' => $outputColumns,
            'lines' => $shown,
            'totals' => $totals,
            'row_count' => $rows->count(),
            'line_count' => $lineCount,
            'page' => $page,
            'last_page' => $lastPage,
            'first_line' => $lineCount ? ($page - 1) * $params['per_page'] + 1 : 0,
            'last_line' => min($lineCount, $page * $params['per_page']),
            'title' => $params['title'] ?: $dataset->label(),
            'summary' => $this->describe($params, $dataset),
            'formula_errors' => $formulaErrors,
        ];
    }

    /**
     * Formula columns as typed (name, formula, format), checked: at most 10, a short name, a formula that is
     * not empty. Each keeps its key (f1, f2…), which places it among the columns. Whether the formula can be
     * read is checked when the report runs, so a mistake is shown there instead of the column vanishing.
     *
     * @param  mixed  $input
     */
    private function formulas($input, array $columns): array
    {
        $formulas = [];
        $used = [];
        foreach (array_slice(array_values(array_filter((array) $input, 'is_array')), 0, 10) as $index => $formula) {
            $expression = mb_substr(trim((string) ($formula['expr'] ?? '')), 0, 300);
            if ($expression === '') {
                continue;
            }
            $key = (string) ($formula['key'] ?? '');
            if (! preg_match('/^f\d{1,3}$/', $key) || isset($used[$key])) {
                $key = 'f' . ($index + 1);
                while (isset($used[$key])) {
                    $key = 'f' . ((int) substr($key, 1) + 1);
                }
            }
            $used[$key] = true;
            $label = mb_substr(trim((string) ($formula['label'] ?? '')), 0, 60);
            $formulas[] = [
                'key' => $key,
                'label' => $label !== '' ? $label : __('reports.formula.default_name', ['number' => count($formulas) + 1]),
                'expr' => $expression,
                'type' => in_array($formula['type'] ?? '', ['money', 'number', 'percent'], true) ? $formula['type'] : 'money',
            ];
        }

        return $formulas;
    }

    /**
     * Formula columns ready to run, keyed by key: the column, its formula tree and the columns it uses.
     * One may use the report's columns and the formula columns before it. A formula that cannot be read
     * is left out and explained in the second list.
     */
    private function compileFormulas(array $formulas, array $columns): array
    {
        $names = [];
        foreach ($columns as $key => $column) {
            $names += [$column['label'] => $key];
        }
        $taken = array_flip(array_map([ReportFormula::class, 'nameKey'], array_keys($names)));

        $compiled = [];
        $errors = [];
        foreach ($formulas as $formula) {
            try {
                if (isset($taken[ReportFormula::nameKey($formula['label'])])) {
                    throw new \InvalidArgumentException(__('reports.formula.name_taken'));
                }
                $tree = ReportFormula::parse($formula['expr'], $names);
            } catch (\InvalidArgumentException $exception) {
                $errors[] = __('reports.formula.skipped', ['name' => $formula['label'], 'error' => $exception->getMessage()]);
                continue;
            }
            $compiled[$formula['key']] = [
                'column' => ['label' => $formula['label'], 'type' => $formula['type'], 'default' => false, 'section' => __('reports.formula.section'), 'formula' => $formula['expr']],
                'tree' => $tree,
                'uses' => ReportFormula::references($tree),
            ];
            $names[$formula['label']] = $formula['key'];
            $taken[ReportFormula::nameKey($formula['label'])] = true;
        }

        return [$compiled, $errors];
    }

    /** Each row with its formula columns worked out (in order, so one formula can use the one before). */
    private function withFormulas(Collection $rows, array $formulas): Collection
    {
        if (! $formulas) {
            return $rows;
        }

        return $rows->map(function ($row) use ($formulas) {
            foreach ($formulas as $key => $formula) {
                $row[$key] = ReportFormula::evaluate($formula['tree'], $row);
            }

            return $row;
        });
    }

    /** Columns that get a total: amounts, numbers and days, and every formula column. */
    private function totalled(array $columns, array $formulas): array
    {
        return array_filter($columns, function ($column, $key) use ($formulas) {
            return isset($formulas[$key]) || in_array($column['type'], ReportDataset::NUMERIC_TYPES, true);
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Totals of these columns over the rows. A percent formula column is not added up (adding percents
     * means nothing): its formula is worked out on the totals instead, e.g. total PF ÷ total gross × 100.
     */
    private function sums(Collection $rows, array $keys, array $formulas): array
    {
        $sums = [];
        $sum = function (string $key) use ($rows, &$sums) {
            if (! array_key_exists($key, $sums)) {
                $sums[$key] = round((float) $rows->sum(function ($row) use ($key) {
                    return (float) ($row[$key] ?? 0);
                }), 2);
            }

            return $sums[$key];
        };
        foreach ($formulas as $key => $formula) {
            if ($formula['column']['type'] === 'percent' && in_array($key, $keys, true)) {
                $values = [];
                foreach ($formula['uses'] as $used) {
                    $values[$used] = $sum($used);
                }
                $sums[$key] = $rows->isEmpty() ? null : ReportFormula::evaluate($formula['tree'], $values);
            }
        }

        $totals = [];
        foreach ($keys as $key) {
            $totals[$key] = $sum($key);
        }

        return $totals;
    }

    /**
     * The CSV of a full result, one row at a time (header, rows / group lines / subtotals, grand total),
     * so an export can write it to disk a chunk at a time.
     */
    public function csvRows(array $result): \Generator
    {
        $columns = $result['columns'];
        // Sr. No. first, as on screen: 1, 2, 3… in the report's order (Seq. No. is the stored number).
        yield array_merge(['Sr. No.'], array_column($columns, 'label'));

        foreach ($result['lines'] as $line) {
            if ($line['kind'] === 'group') {
                yield [$line['label'] . ' (' . $line['count'] . ')'];
                continue;
            }
            $cells = [$line['kind'] === 'subtotal' ? $line['label'] : (string) ($line['serial'] ?? '')];
            foreach ($columns as $key => $column) {
                $value = $line['values'][$key] ?? null;
                $cells[] = $line['kind'] === 'subtotal' && ! array_key_exists($key, $line['values'])
                    ? ''
                    : $this->csvValue($value, $column['type']);
            }
            yield $cells;
        }

        $total = ['Grand Total (' . $result['row_count'] . ' records)'];
        foreach ($columns as $key => $column) {
            $total[] = array_key_exists($key, $result['totals']) ? $this->csvValue($result['totals'][$key], $column['type']) : '';
        }
        yield $total;
    }

    private function filteredRows(ReportDataset $dataset, array $params, array $available, array $columns, array $formulas = []): Collection
    {
        $rows = $this->withFormulas($this->baseRows($dataset, $params), $formulas);

        if ($params['search'] !== '') {
            $needle = mb_strtolower($params['search']);
            $searchKeys = array_unique(array_merge(array_keys($columns), ['employee_code', 'employee_name']));
            $rows = $rows->filter(function ($row) use ($needle, $searchKeys) {
                foreach ($searchKeys as $key) {
                    if (isset($row[$key]) && ! is_bool($row[$key]) && mb_strpos(mb_strtolower((string) $row[$key]), $needle) !== false) {
                        return true;
                    }
                }

                return false;
            });
        }

        if ($params['conditions']) {
            $rows = $rows->filter(function ($row) use ($params, $available) {
                $results = array_map(function ($condition) use ($row, $available) {
                    return $this->matches($row[$condition['column']] ?? null, $condition, $available[$condition['column']]['type']);
                }, $params['conditions']);

                return $params['match'] === 'any' ? in_array(true, $results, true) : ! in_array(false, $results, true);
            });
        }

        return $rows->values();
    }

    /**
     * Salary Register in the Paysheet's layout: the paysheet of every month in the range, with only the salary
     * rows the report's filters, conditions and search keep. Same data as the Paysheet page of each month.
     */
    public function paysheet(array $params): array
    {
        $dataset = $this->dataset(self::PAYSHEET_DATASET);
        $params['dataset'] = self::PAYSHEET_DATASET;
        $available = $dataset->columns();
        $rowIds = $this->filteredRows($dataset, $params, $available, $available)
            ->pluck('payroll_row_id')->filter()->map(function ($id) {
                return (int) $id;
            })->values()->all();
        $data = app(\App\Repositories\PaysheetRepository::class)->forMonths($params['month_from'], $params['month_to'], $rowIds, $params['paysheet_details']);
        $from = Carbon::createFromFormat('Y-m', $params['month_from']);
        $to = Carbon::createFromFormat('Y-m', $params['month_to']);
        $period = $params['month_from'] === $params['month_to']
            ? 'FOR THE MONTH ' . strtoupper($from->format('F Y'))
            : 'FROM ' . strtoupper($from->format('F Y')) . ' TO ' . strtoupper($to->format('F Y'));

        return $data + [
            'title' => $params['title'] ?: $dataset->label(),
            'summary' => $this->describe($params, $dataset),
            'sheetHeading' => 'EMPLOYEE PAYSHEET ' . $period,
            'sheetTitle' => 'Paysheet ' . ($params['month_from'] === $params['month_to'] ? $from->format('M Y') : $from->format('M Y') . ' - ' . $to->format('M Y')),
            'fileName' => 'Paysheet-' . $params['month_from'] . ($params['month_from'] === $params['month_to'] ? '' : '-to-' . $params['month_to']),
        ];
    }

    /** Dataset rows for the period/employee filters, cached until payroll data changes. */
    private function baseRows(ReportDataset $dataset, array $params): Collection
    {
        $baseKeys = ['dataset', 'month_from', 'month_to', 'year', 'date_from', 'date_to', 'as_on', 'departments', 'categories', 'employees',
            'leave_types', 'employee_status', 'salary_status', 'salary_state', 'leave_status', 'pf', 'esic', 'tds'];
        $base = array_intersect_key($params, array_flip($baseKeys));
        $memoKey = md5(json_encode($base));

        if (! isset($this->rowMemo[$memoKey])) {
            // Bump ROWS_VERSION whenever a dataset changes the shape of its rows.
            $this->rowMemo[$memoKey] = collect(TableCache::remember('reports', $base + ['rows_version' => self::ROWS_VERSION], function () use ($dataset, $base) {
                return $dataset->rows($base)->values()->all();
            }));
        }

        return $this->rowMemo[$memoKey];
    }

    private function sorted(Collection $rows, array $params, array $available, ReportDataset $dataset): Collection
    {
        [$defaultKey, $defaultDir] = $dataset->defaultSort();
        $key = isset($available[$params['sort_by']]) ? $params['sort_by'] : $defaultKey;
        $dir = isset($available[$params['sort_by']]) ? $params['sort_dir'] : $defaultDir;
        // Sequence No. sorts as a number (2.5 before 3 and 10), though it is shown as text.
        $type = $key === 'serial_no' ? 'serial' : ($available[$key]['type'] ?? 'text');
        // Equal values: Sr. No. order (without one last), then employee code.
        $tieBreaks = array_values(array_filter(['serial_no', 'employee_code'], function ($column) use ($available, $key) {
            return isset($available[$column]) && $column !== $key;
        }));

        $rows = $rows->sort(function ($a, $b) use ($key, $dir, $type, $tieBreaks) {
            $result = $this->compare($a[$key] ?? null, $b[$key] ?? null, $type);
            foreach ($tieBreaks as $tieBreak) {
                if ($result !== 0) {
                    break;
                }
                $result = $this->compare($a[$tieBreak] ?? null, $b[$tieBreak] ?? null, $tieBreak === 'serial_no' ? 'serial' : 'text');
            }

            return $dir === 'desc' ? -$result : $result;
        })->values();

        if (! empty($params['merge_employee']) && isset($available['employee_code'])) {
            // Keep the sort order between employees, but bring each employee's rows together.
            $rows = $rows->groupBy(function ($row) {
                return (string) ($row['employee_code'] ?? '') . '|' . (string) ($row['employee_name'] ?? '');
            })->flatten(1)->values();
        }

        return $rows;
    }

    /**
     * Marks rows of the same employee that follow each other: the first gets 'span' (how many rows
     * its employee cells cover), the rest get span 0 and leave those cells out.
     */
    private function mergeEmployeeCells(Collection $lines, array $columns): Collection
    {
        $identity = array_values(array_intersect(ReportDataset::EMPLOYEE_COLUMNS, array_keys($columns)));
        if (! $identity) {
            return $lines;
        }

        $lines = $lines->values()->all();
        $keyOf = function (array $line) {
            return $line['kind'] === 'row' ? (string) ($line['values']['employee_code'] ?? '') . '|' . (string) ($line['values']['employee_name'] ?? '') : null;
        };
        for ($i = 0, $count = count($lines); $i < $count; $i++) {
            $key = $keyOf($lines[$i]);
            if ($key === null || $key === '|') {
                continue;
            }
            $end = $i;
            while ($end + 1 < $count && $keyOf($lines[$end + 1]) === $key) {
                $end++;
            }
            if ($end > $i) {
                $lines[$i]['span'] = $end - $i + 1;
                $lines[$i]['merged'] = $identity;
                for ($j = $i + 1; $j <= $end; $j++) {
                    $lines[$j]['span'] = 0;
                    $lines[$j]['merged'] = $identity;
                }
            }
            $i = $end;
        }

        return collect($lines);
    }

    /** Group rows by one column: detail lines with subtotals, or one summary line per group. */
    private function grouped(Collection $rows, array $params, array $available, array $columns, array $formulas = []): array
    {
        $groupKey = $params['group_by'];
        $groupType = $available[$groupKey]['type'];
        $numeric = array_diff_key($this->totalled($columns, $formulas), [$groupKey => true]);

        $groups = $rows->groupBy(function ($row) use ($groupKey) {
            $value = $row[$groupKey] ?? null;

            return is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value;
        });

        $sums = function (Collection $groupRows) use ($numeric, $formulas) {
            return $this->sums($groupRows, array_keys($numeric), $formulas);
        };

        if ($params['mode'] === 'summary') {
            $summaryColumns = [
                $groupKey => $available[$groupKey],
                'row_count' => ['label' => 'Records', 'type' => 'number', 'default' => true, 'section' => ''],
            ] + $numeric;
            $lines = $groups->map(function (Collection $groupRows) use ($groupKey, $sums) {
                return ['kind' => 'row', 'values' => [$groupKey => $groupRows->first()[$groupKey] ?? null, 'row_count' => $groupRows->count()] + $sums($groupRows)];
            })->values();

            $sortKey = isset($summaryColumns[$params['sort_by']]) ? $params['sort_by'] : $groupKey;
            $sortDir = isset($summaryColumns[$params['sort_by']]) ? $params['sort_dir'] : 'asc';
            $sortType = $summaryColumns[$sortKey]['type'];
            $lines = $lines->sort(function ($a, $b) use ($sortKey, $sortType, $sortDir) {
                $result = $this->compare($a['values'][$sortKey] ?? null, $b['values'][$sortKey] ?? null, $sortType);

                return $sortDir === 'desc' ? -$result : $result;
            })->values();

            return [$lines, $summaryColumns];
        }

        $dataset = $this->dataset($params['dataset']);
        $ordered = $groups->sortBy(function ($groupRows, $value) {
            return $value;
        }, SORT_NATURAL | SORT_FLAG_CASE);
        if ($params['sort_by'] === $groupKey && $params['sort_dir'] === 'desc') {
            $ordered = $ordered->reverse();
        }

        $lines = collect();
        foreach ($ordered as $value => $groupRows) {
            $label = $this->format($groupRows->first()[$groupKey] ?? null, $groupType) ?: __('reports.summary.blank');
            $lines->push(['kind' => 'group', 'label' => __('reports.summary.group', ['column' => $available[$groupKey]['label'], 'value' => $label]), 'count' => $groupRows->count()]);
            foreach ($this->sorted($groupRows, $params, $available, $dataset) as $row) {
                $lines->push(['kind' => 'row', 'values' => $row]);
            }
            $lines->push(['kind' => 'subtotal', 'label' => __('reports.summary.subtotal', ['value' => $label]), 'values' => $sums($groupRows)]);
        }

        return [$lines, $columns];
    }

    /**
     * @param  mixed  $value
     */
    private function matches($value, array $condition, string $type): bool
    {
        $op = $condition['op'];
        $target = $condition['value'];
        $isEmpty = $value === null || $value === '';

        if ($op === 'empty') {
            return $isEmpty;
        }
        if ($op === 'not_empty') {
            return ! $isEmpty;
        }
        if ($type === 'yesno') {
            $value = $value === null ? '' : ($value ? 'yes' : 'no');
            $target = in_array(strtolower($target), ['1', 'yes', 'y', 'true'], true) ? 'yes' : 'no';
        }

        if (in_array($op, ['contains', 'not_contains', 'starts'], true)) {
            $haystack = mb_strtolower((string) $value);
            $needle = mb_strtolower($target);
            if ($op === 'starts') {
                return $needle === '' || mb_strpos($haystack, $needle) === 0;
            }
            $found = $needle === '' || mb_strpos($haystack, $needle) !== false;

            return $op === 'contains' ? $found : ! $found;
        }

        if (in_array($type, array_merge(ReportDataset::NUMERIC_TYPES, ['percent']), true)) {
            if ($isEmpty && ! in_array($op, ['neq'], true)) {
                return false;
            }
            $value = (float) $value;
            $target = (float) str_replace(',', '', $target);
        } else {
            $value = mb_strtolower((string) $value);
            $target = mb_strtolower($target);
        }

        switch ($op) {
            case 'eq': return $value == $target;
            case 'neq': return $value != $target;
            case 'gt': return $value > $target;
            case 'gte': return $value >= $target;
            case 'lt': return $value < $target;
            case 'lte': return $value <= $target;
        }

        return true;
    }

    /**
     * @param  mixed  $a
     * @param  mixed  $b
     */
    private function compare($a, $b, string $type): int
    {
        // Blanks always last.
        if ($a === null || $a === '') {
            return ($b === null || $b === '') ? 0 : 1;
        }
        if ($b === null || $b === '') {
            return -1;
        }
        if (in_array($type, array_merge(ReportDataset::NUMERIC_TYPES, ['percent', 'serial']), true) || is_bool($a)) {
            return (float) $a <=> (float) $b;
        }

        return strnatcasecmp((string) $a, (string) $b);
    }

    /**
     * @param  mixed  $value
     */
    public function format($value, string $type): string
    {
        return \App\Support\ReportValue::format($value, $type);
    }

    /**
     * Value for CSV: plain numbers (no commas) so Excel can total them.
     *
     * @param  mixed  $value
     */
    public function csvValue($value, string $type): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (in_array($type, ['money'], true)) {
            return number_format((float) $value, 2, '.', '');
        }
        if (in_array($type, ['days', 'number', 'percent'], true)) {
            return (string) round((float) $value, 2);
        }

        return $this->format($value, $type);
    }

    /** 1234567.5 -> 12,34,567.50 (Indian grouping). */
    public static function indian(float $number, int $decimals = 2): string
    {
        return Money::format($number, $decimals);
    }

    /** Plain-language description of the filters, printed on screen, PDF and saved reports. */
    public function describe(array $params, ReportDataset $dataset): array
    {
        $parts = [];
        switch ($dataset->period()) {
            case 'month_range':
                $from = $this->format($params['month_from'], 'month');
                $to = $this->format($params['month_to'], 'month');
                $parts[] = __('reports.summary.month_range', ['label' => $dataset->periodLabel(), 'period' => $from === $to ? $from : $from . ' – ' . $to]);
                break;
            case 'upto_month':
                $parts[] = __('reports.summary.upto_month', ['label' => $dataset->periodLabel(), 'month' => $this->format($params['month_to'], 'month')]);
                break;
            case 'year':
                $parts[] = __('reports.summary.year', ['year' => $params['year']]);
                break;
            case 'date_range':
                $parts[] = __('reports.summary.date_range', ['label' => $dataset->periodLabel(), 'from' => $this->format($params['date_from'], 'date'), 'to' => $this->format($params['date_to'], 'date')]);
                break;
            case 'as_on':
                $parts[] = __('reports.summary.as_on', ['date' => $this->format($params['as_on'], 'date')]);
                break;
        }

        if ($params['departments']) {
            $parts[] = __('reports.summary.department', ['names' => \App\Models\Department::whereIn('id', $params['departments'])->orderBy('name')->pluck('name')->implode(', ')]);
        }
        if ($params['categories']) {
            $parts[] = __('reports.summary.category', ['names' => collect(\App\Support\CategoryFilter::options())->only($params['categories'])->implode(', ')]);
        }
        if ($params['employees']) {
            $names = \App\Models\Employee::whereIn('id', $params['employees'])->orderBySerial()->pluck('name');
            $parts[] = __('reports.summary.employee', ['names' => $names->count() > 5
                ? __('reports.summary.more', ['names' => $names->take(5)->implode(', '), 'count' => $names->count() - 5])
                : $names->implode(', ')]);
        }
        $status = $params['employee_status'] ?: $dataset->defaultEmployeeStatus();
        if ($status !== 'all') {
            $parts[] = __('reports.summary.employees_' . $status);
        }
        foreach (['salary_status', 'salary_state'] as $key) {
            if (! empty($params[$key]) && in_array($key, $this->filterKeysFor($dataset), true)) {
                $parts[] = __('reports.summary.' . $key . '_' . $params[$key]);
            }
        }
        foreach (['pf' => 'PF', 'esic' => 'ESIC', 'tds' => 'TDS'] as $key => $flag) {
            if (! empty($params[$key]) && in_array($key, $this->filterKeysFor($dataset), true)) {
                $parts[] = __('reports.summary.flag_' . $params[$key], ['flag' => $flag]);
            }
        }
        if ($params['leave_status']) {
            $parts[] = __('reports.summary.leave_status', ['status' => collect($params['leave_status'])->map(function ($status) {
                return \App\Support\PayrollConstants::leaveStatusLabel($status);
            })->implode(' / ')]);
        }
        if ($params['leave_types']) {
            $parts[] = __('reports.summary.leave_type', ['names' => \App\Models\LeaveType::whereIn('id', $params['leave_types'])->pluck('name')->implode(', ')]);
        }

        $columns = $dataset->columns();
        foreach ($params['conditions'] as $condition) {
            $column = $columns[$condition['column']];
            $parts[] = $column['label'] . ' ' . self::OPERATORS[$condition['op']]
                . (in_array($condition['op'], ['empty', 'not_empty'], true) ? '' : ' ' . $condition['value']);
        }
        if (count($params['conditions']) > 1) {
            $parts[] = __('reports.summary.match_' . $params['match']);
        }
        if ($params['search'] !== '') {
            $parts[] = __('reports.summary.search', ['text' => $params['search']]);
        }
        foreach ($params['formulas'] ?? [] as $formula) {
            $parts[] = __('reports.summary.formula', ['name' => $formula['label'], 'formula' => $formula['expr']]);
        }
        if ($params['group_by']) {
            $parts[] = __($params['mode'] === 'summary' ? 'reports.summary.summary_by' : 'reports.summary.grouped_by', ['column' => $columns[$params['group_by']]['label']]);
        }

        return $parts;
    }

    /**
     * Yes/No style filter: one option picked = that option; both or none = no filter ('').
     *
     * @param  string|string[]|null  $value
     */
    private function onePicked($value, array $allowed): string
    {
        $picked = array_values(array_intersect($allowed, array_map('strval', (array) $value)));

        return count($picked) === 1 ? $picked[0] : '';
    }

    /**
     * Working / Separated: one = that, both = 'all', none = the report's default ('').
     *
     * @param  string|string[]|null  $value
     */
    private function employeeStatus($value): string
    {
        $picked = array_values(array_intersect(['working', 'separated', 'all'], array_map('strval', (array) $value)));
        if (in_array('all', $picked, true) || count($picked) === 2) {
            return 'all';
        }

        return $picked[0] ?? '';
    }

    /**
     * Leave statuses picked (pending / approved / rejected), as numbers.
     *
     * @param  int|string|array|null  $value
     */
    private function leaveStatuses($value): array
    {
        return array_values(array_intersect([1, 2, 3], array_map('intval', (array) $value)));
    }
    private function filterKeysFor(ReportDataset $dataset): array
    {
        return array_merge($dataset->filterKeys(), ['salary_status', 'salary_state']);
    }

    /**
     * @param  mixed  $input
     */
    private function conditions($input, array $columns): array
    {
        $conditions = [];
        foreach (array_slice((array) $input, 0, 10) as $condition) {
            if (! is_array($condition)) {
                continue;
            }
            $column = (string) ($condition['column'] ?? '');
            $op = (string) ($condition['op'] ?? '');
            if (! isset($columns[$column], self::OPERATORS[$op])) {
                continue;
            }
            $value = mb_substr(trim((string) ($condition['value'] ?? '')), 0, 100);
            if ($value === '' && ! in_array($op, ['empty', 'not_empty'], true)) {
                continue;
            }
            $conditions[] = ['column' => $column, 'op' => $op, 'value' => $value];
        }

        return $conditions;
    }

    /**
     * @param  mixed  $value
     */
    private function token($value)
    {
        if (! is_string($value) || strpos($value, '@') !== 0) {
            return $value;
        }

        $today = Carbon::today();
        $fyStart = $this->fyStart();

        return [
            '@this_month' => $today->format('Y-m'),
            '@last_month' => $today->copy()->subMonthNoOverflow()->format('Y-m'),
            '@month_before_last' => $today->copy()->subMonthsNoOverflow(2)->format('Y-m'),
            '@fy_start_month' => $fyStart->format('Y-m'),
            '@fy_start' => $fyStart->toDateString(),
            '@last_fy_start_month' => $fyStart->copy()->subYear()->format('Y-m'),
            '@last_fy_end_month' => $fyStart->copy()->subMonth()->format('Y-m'),
            '@month_start' => $today->copy()->startOfMonth()->toDateString(),
            '@today' => $today->toDateString(),
            '@this_year' => (string) $today->year,
        ][$value] ?? null;
    }

    /** Indian financial year starts on 1 April. */
    private function fyStart(): Carbon
    {
        $today = Carbon::today();

        return Carbon::create($today->month >= 4 ? $today->year : $today->year - 1, 4, 1);
    }

    /**
     * @param  mixed  $value
     */
    private function month($value, string $default): string
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : $default;
    }

    /**
     * @param  mixed  $value
     */
    private function date($value, string $default): string
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $value)->toDateString();
            } catch (\Exception $exception) {
                return $default;
            }
        }

        return $default;
    }

    /**
     * @param  int|string|array|null  $values
     */
    private function ids($values): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) $values), function ($id) {
            return $id > 0;
        })));
    }
}
