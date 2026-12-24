<?php

namespace App\Repositories;

use App\Models\AttendanceEntry;
use App\Models\Department;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Models\PayrollRun;
use App\Models\SalaryHead;
use App\Support\PayrollConstants;
use Carbon\Carbon;

/**
 * Paysheet of a payroll run (the old system's columns): per employee the days (present, each
 * leave type, absent), rates, earnings, gross, statutory and other deductions, total deductions
 * and net payable, plus totals. Shown in the run view and printed from there.
 */
class PaysheetRepository
{
    private SettingRepository $settings;

    public function __construct(SettingRepository $settings)
    {
        $this->settings = $settings;
    }

    /** Salary rows of a run, in serial order, with what the sheet needs. */
    public function runRows(PayrollRun $payrollRun)
    {
        return PayrollEmployee::ofRunInSerialOrder($payrollRun->id, ['employee.department', 'items', 'run.period']);
    }

    /**
     * Paysheet of a run (the old system's columns): per employee the days (present, each
     * leave type, absent), rates, earnings, gross, statutory and other deductions, total
     * deductions and net payable, plus totals. Shown in the run view and printed from there.
     */
    /**
     * $details false (default): Basic, DA and Other (every other Add head) as columns, and every Deduct
     * head with the advance inside Less Other. true: a column for every Add head and every deduction by
     * its own name ("Paysheet details"). $from / $to: only employees whose code is in that range (either
     * may be left empty; codes compare as numbers, so 900 comes before 1200).
     */
    public function forRun(PayrollRun $payrollRun, bool $details = false, ?string $from = null, ?string $to = null, ?string $category = null, array $filters = [], ?array $onlyRows = null): array
    {
        $payrollRun->load('period');
        $from = trim((string) $from);
        $to = trim((string) $to);
        // Employee Category: a category id, or "none" (no category / one removed from the master).
        $categories = \App\Support\CategoryFilter::options();
        $category = array_key_exists((string) $category, $categories) ? (string) $category : '';
        // The Filters form (bank, PF, ESIC, department, dates…): App\Support\PaysheetFilters.
        $filters = \App\Support\PaysheetFilters::fromInput($filters);
        $allRows = $this->runRows($payrollRun);
        if ($filters['f_search'] !== '') {
            $allRows->loadMissing(['employee.grade', 'employee.category']);
        }
        $cut = function (PayrollEmployee $row, string $formula) {
            return (float) $row->items->filter(function ($item) use ($formula) {
                return ($item->meta['formula'] ?? '') === $formula;
            })->sum('amount');
        };
        // $onlyRows: payroll row ids picked elsewhere (Payroll Reports → Salary Register as a paysheet).
        $only = $onlyRows === null ? null : array_flip($onlyRows);
        $rows = $allRows->filter(function (PayrollEmployee $row) use ($from, $to, $category, $filters, $cut, $only) {
            if ($only !== null && ! isset($only[$row->id])) {
                return false;
            }
            $code = (string) optional($row->employee)->employee_code;

            return ($from === '' || strnatcasecmp($code, $from) >= 0) && ($to === '' || strnatcasecmp($code, $to) <= 0)
                && ($category === '' || ($row->employee && \App\Support\CategoryFilter::key($row->employee) === $category))
                && \App\Support\PaysheetFilters::matches($row, $filters, $cut($row, PayrollConstants::FORMULA_EMPLOYEE_PF), $cut($row, PayrollConstants::FORMULA_EMPLOYEE_ESIC));
        })->values();
        $filterOptions = \App\Support\PaysheetFilters::options($allRows);
        $start = Carbon::parse($payrollRun->period->start_date)->toDateString();
        $end = Carbon::parse($payrollRun->period->end_date)->toDateString();
        $leaveTypes = LeaveType::where('status', PayrollConstants::STATUS_ACTIVE)->orderBy('id')->get(['id', 'code']);

        // Leave days by type for the month (half days count 0.5).
        $leaveDays = [];
        AttendanceEntry::whereIn('employee_id', $rows->pluck('employee_id'))
            ->whereBetween('attendance_date', [$start, $end])
            ->where('status', PayrollConstants::ATTENDANCE_LEAVE)
            ->selectRaw("employee_id, leave_type_id, SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) AS days")
            ->groupBy('employee_id', 'leave_type_id')
            ->get()
            ->each(function ($entry) use (&$leaveDays) {
                $leaveDays[$entry->employee_id][(int) $entry->leave_type_id] = (float) $entry->days;
            });

        $byFormula = function (PayrollEmployee $row, string $formula) {
            return round((float) $row->items->filter(function ($item) use ($formula) {
                return ($item->meta['formula'] ?? '') === $formula;
            })->sum('amount'), 2);
        };
        // Columns: Basic and DA; with details every other Add head too (in head order), else one Other column.
        // Short headings keep the paysheet narrow; a head without its own short name has its long words shortened.
        $short = ['hra' => 'HRA', 'conveyance' => 'Conv.', 'special_allowance' => 'Spl. Allow.'];
        $shorten = function (string $name) {
            return \App\Support\PaysheetColumns::shortName($name);
        };
        $columns = [SalaryHead::BASIC => 'Basic', SalaryHead::DA => 'DA'];
        if ($details) {
            $columns += SalaryHead::whereNotIn('code', [SalaryHead::BASIC, SalaryHead::DA])
                ->where('add_deduct', SalaryHead::ADD)->where('is_active', true)->orderBy('sequence')->get()
                ->mapWithKeys(function (SalaryHead $head) use ($short, $shorten) {
                    return [$head->variable() => $short[$head->code] ?? $shorten($head->name)];
                })->all();
        }
        $heads = SalaryHead::withTrashed()->get()->keyBy(function (SalaryHead $head) {
            return $head->variable();
        });
        $lessOther = optional($heads->get(SalaryHead::OTHER_EXPENSE))->name ?: 'Other Expense';
        $sheet = $rows->map(function (PayrollEmployee $row) use ($leaveTypes, $leaveDays, $byFormula, $columns, $details, $heads, $lessOther) {
            $earnings = $row->payslipEarnings();
            $earned = $earnings['earned'];
            $monthly = $earnings['monthly'];
            $folded = $earnings['folded'];
            $treatment = function ($item) {
                return $item->meta['pay_treatment'] ?? ($item->component_type === PayrollConstants::COMPONENT_DEDUCTION ? PayrollConstants::TREATMENT_EMPLOYEE_DEDUCTION
                    : ($item->component_type === PayrollConstants::COMPONENT_EARNING ? PayrollConstants::TREATMENT_EARNING : PayrollConstants::TREATMENT_COMPANY_COST));
            };
            $statutory = [PayrollConstants::FORMULA_EMPLOYEE_PF, PayrollConstants::FORMULA_EMPLOYEE_ESIC, PayrollConstants::FORMULA_MONTHLY_TAX];
            // Earnings outside the salary parts: arrears, incentives, corrections.
            $arrears = round((float) $row->items->filter(function ($item) use ($folded, $treatment) {
                return $treatment($item) === PayrollConstants::TREATMENT_EARNING && ! in_array($item->id, $folded, true);
            })->sum('amount'), 2);
            // Deductions other than PF / ESIC / TDS: with details each by its head's name; otherwise the advance
            // and every Deduct head added in the master together in Less Other (as on the payslip).
            $otherDeductions = $row->items->filter(function ($item) use ($folded, $treatment, $statutory) {
                return $treatment($item) === PayrollConstants::TREATMENT_EMPLOYEE_DEDUCTION && ! in_array($item->id, $folded, true) && ! in_array($item->meta['formula'] ?? '', $statutory, true);
            })->groupBy(function ($item) use ($details, $heads, $lessOther) {
                $formula = (string) ($item->meta['formula'] ?? '');
                if ($details) {
                    return optional($heads->get($formula))->name ?: $item->component_name;
                }
                $inOther = in_array($formula, [SalaryHead::OTHER_EXPENSE, SalaryHead::LOAN_AMOUNT], true) || strpos($formula, SalaryHead::VARIABLE_PREFIX) === 0;

                return $inOther ? $lessOther : $item->component_name;
            })->map(function ($items) {
                return round((float) $items->sum('amount'), 2);
            });
            $pf = $byFormula($row, PayrollConstants::FORMULA_EMPLOYEE_PF);
            // The wage PF was cut on (after its ceiling), kept on the PF line.
            $pfLine = $row->items->first(function ($item) {
                return ($item->meta['formula'] ?? '') === PayrollConstants::FORMULA_EMPLOYEE_PF;
            });
            $pfWage = $pf > 0 ? round((float) ($pfLine->meta['pf_wage'] ?? 0), 2) : 0.0;
            $esic = $byFormula($row, PayrollConstants::FORMULA_EMPLOYEE_ESIC);
            $tds = $byFormula($row, PayrollConstants::FORMULA_MONTHLY_TAX);
            $gross = round($earnings['total'] + $arrears, 2);
            $totalDeductions = round($pf + $esic + $tds + $otherDeductions->sum(), 2);
            $leaves = $leaveTypes->mapWithKeys(function ($type) use ($leaveDays, $row) {
                return [$type->code => (float) ($leaveDays[$row->employee_id][$type->id] ?? 0)];
            })->all();

            return [
                'row' => $row,
                'employee' => $row->employee,
                'present' => max(0, round((float) $row->payable_days - array_sum($leaves), 1)),
                'leaves' => $leaves,
                'absent' => (float) $row->absent_days,
                'rates' => array_combine(array_values($columns), array_map(function ($key) use ($monthly, $earnings) {
                    // Heads inside Other keep their own monthly rate in other_monthly.
                    return $key === SalaryHead::OTHER ? ($earnings['other_monthly'][$key] ?? 0) : ($monthly[$key] ?? $earnings['other_monthly'][$key] ?? 0);
                }, array_keys($columns))) + ($details ? [] : [
                    'Other' => round(array_sum(array_diff_key($monthly, $columns)), 2),
                ]),
                // Basic and DA, then Arrears, then Other Allow. and the other heads.
                'earn' => (function ($earn) use ($arrears) {
                    return array_slice($earn, 0, 2, true) + ['Arrears' => $arrears] + array_slice($earn, 2, null, true);
                })(array_combine(array_values($columns), array_map(function ($key) use ($earned, $earnings) {
                    return $key === SalaryHead::OTHER ? ($earnings['other_parts'][$key] ?? 0) : ($earned[$key] ?? $earnings['other_parts'][$key] ?? 0);
                }, array_keys($columns))) + ($details ? [] : [
                    // Every Add head but Basic / DA together.
                    'Other' => round(array_sum(array_diff_key($earned, $columns)), 2),
                ])),
                'gross' => $gross,
                'pf' => $pf,
                'pf_wage' => $pfWage,
                'tds' => $tds,
                'esic' => $esic,
                'other_deductions' => $otherDeductions->all(),
                'total_deductions' => $totalDeductions,
                'net' => (float) $row->net_pay,
                'monthly' => $row->monthlyGross(),
            ];
        });
        if ($details) {
            // Details: every Deduct head (in head order, TDS has its own column) as its own line, 0.00 when not
            // cut, so the lines match from employee to employee; anything else cut follows by its name.
            $statutoryHeads = [PayrollConstants::FORMULA_EMPLOYEE_PF, PayrollConstants::FORMULA_EMPLOYEE_ESIC, PayrollConstants::FORMULA_MONTHLY_TAX, SalaryHead::FIXED_TDS];
            $deductNames = SalaryHead::where('add_deduct', SalaryHead::DEDUCT)->where('is_active', true)->orderBy('sequence')->get()
                ->reject(function (SalaryHead $head) use ($statutoryHeads) {
                    return in_array($head->variable(), $statutoryHeads, true);
                })->pluck('name');
            $deductNames = $deductNames->merge($sheet->flatMap(function ($line) {
                return array_keys($line['other_deductions']);
            }))->unique()->values()->all();
            $sheet = $sheet->map(function ($line) use ($deductNames) {
                $line['deduct'] = array_combine($deductNames, array_map(function ($name) use ($line) {
                    return $line['other_deductions'][$name] ?? 0;
                }, $deductNames));

                return $line;
            });
        }
        $settings = $this->settings->all();
        $totals = $this->totals($sheet);

        return [
            'details' => $details,
            'codeFrom' => $from,
            'codeTo' => $to,
            'category' => $category,
            'categories' => $categories,
            'filters' => $filters,
            'filterOptions' => $filterOptions,
            // The Search box has its own place on the toolbar: not counted on the Filters button.
            'filtersUsed' => count(\App\Support\PaysheetFilters::used(['f_search' => ''] + $filters)),
            // Shown on the printed / downloaded sheet's header only when a filter is used ('' for everyone).
            'scope' => implode(' · ', array_filter([
                $from !== '' || $to !== '' ? 'Emp. Code ' . ($from !== '' ? $from : 'first') . ' to ' . ($to !== '' ? $to : 'last') : '',
                $category !== '' ? 'Category: ' . $categories[$category] : '',
                \App\Support\PaysheetFilters::describe($filters, $filterOptions),
            ])),
            'run' => $payrollRun,
            'sheet' => $sheet,
            'transferred' => $rows->where('status', PayrollConstants::PAYROLL_PAID)->count(),
            'leaveCodes' => $leaveTypes->pluck('code')->all(),
            'company' => ($settings['report_company_name'] ?? null) ?: config('payroll_reports.company.name'),
            'totals' => $totals,
        ];
    }

    /** Totals of a paysheet: the amounts, and each line of Rates / Earnings / Deductions by its name. */
    private function totals($sheet): array
    {
        $sum = function (callable $value) use ($sheet) {
            return round($sheet->sum($value), 2);
        };
        $totals = [
            'gross' => $sum(function ($line) { return $line['gross']; }),
            'pf' => $sum(function ($line) { return $line['pf']; }),
            'pf_wage' => $sum(function ($line) { return $line['pf_wage']; }),
            'tds' => $sum(function ($line) { return $line['tds']; }),
            'esic' => $sum(function ($line) { return $line['esic']; }),
            'other' => $sum(function ($line) { return array_sum($line['other_deductions']); }),
            'deductions' => $sum(function ($line) { return $line['total_deductions']; }),
            'net' => $sum(function ($line) { return $line['net']; }),
            'monthly' => $sum(function ($line) { return $line['monthly']; }),
        ];
        foreach (['rates', 'earn', 'deduct'] as $group) {
            foreach (array_keys($sheet->first()[$group] ?? []) as $key) {
                $totals[$group . ':' . $key] = $sum(function ($line) use ($group, $key) { return $line[$group][$key] ?? 0; });
            }
        }

        return $totals;
    }

    /**
     * Payroll Reports → Salary Register shown as a paysheet: the paysheet of every month from $monthFrom to
     * $monthTo (the latest revision of each), only the payroll rows in $rowIds (the report's filters), on one
     * sheet. The month and year stand where the SL No. is; an employee's months come one under the other.
     */
    public function forMonths(string $monthFrom, string $monthTo, array $rowIds, bool $details = false): array
    {
        $runs = PayrollRun::query()
            ->join('payroll_periods as p', 'p.id', '=', 'payroll_runs.payroll_period_id')
            ->whereNull('p.deleted_at')
            ->whereBetween('p.period_key', [$monthFrom, $monthTo])
            ->orderBy('p.period_key')->orderBy('payroll_runs.revision')
            ->get(['payroll_runs.*', 'p.period_key'])
            // Only the latest revision of each month counts.
            ->keyBy('period_key');

        $sheet = collect();
        $leaveCodes = [];
        $transferred = 0;
        $company = null;
        foreach ($runs as $periodKey => $run) {
            $data = $this->forRun($run, $details, null, null, '', [], $rowIds);
            $label = Carbon::createFromFormat('Y-m', $periodKey)->format('M Y');
            foreach ($data['sheet'] as $line) {
                $sheet->push($line + ['month' => $periodKey, 'month_label' => $label]);
            }
            $leaveCodes = array_values(array_unique(array_merge($leaveCodes, $data['leaveCodes'])));
            $transferred += $data['transferred'];
            $company = $data['company'];
        }

        // Months can differ in their lines (with details, the deductions cut): every line gets them all, 0 when not there.
        foreach (['rates', 'earn', 'deduct'] as $group) {
            $keys = $sheet->flatMap(function ($line) use ($group) {
                return array_keys($line[$group] ?? []);
            })->unique()->values()->all();
            if (! $keys) {
                continue;
            }
            $sheet = $sheet->map(function ($line) use ($group, $keys) {
                $line[$group] = array_combine($keys, array_map(function ($key) use ($line, $group) {
                    return $line[$group][$key] ?? 0;
                }, $keys));

                return $line;
            });
        }
        $sheet = $sheet->sortBy(function ($line) {
            return \App\Models\Employee::serialSortKey($line['employee']) . '|' . $line['month'];
        })->values();
        if (! $company) {
            $settings = $this->settings->all();
            $company = ($settings['report_company_name'] ?? null) ?: config('payroll_reports.company.name');
        }

        return [
            'details' => $details,
            'sheet' => $sheet,
            'totals' => $this->totals($sheet),
            'leaveCodes' => $leaveCodes ?: LeaveType::where('status', PayrollConstants::STATUS_ACTIVE)->orderBy('id')->pluck('code')->all(),
            'transferred' => $transferred,
            'company' => $company,
            'months' => $sheet->pluck('month')->unique()->count(),
        ];
    }

    /** Department id => name, for the register filter. */
    public function departmentOptions()
    {
        return Department::orderBy('name')->pluck('name', 'id');
    }
}
