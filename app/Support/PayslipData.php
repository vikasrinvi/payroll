<?php

namespace App\Support;

use App\Models\PayrollEmployee;
use App\Models\SalaryHead;
use Carbon\Carbon;

/**
 * Everything a payslip shows, as plain data. A transferred salary keeps the copy made when it was
 * transferred (payroll_employees.payslip_snapshot), so later changes to salary heads, the employee,
 * attendance or Settings never change a payslip already paid. Drafts are always built fresh.
 */
class PayslipData
{
    /** Version of the saved copy; a copy of another version is built again. */
    public const VERSION = 1;

    /** The payslip of this salary: the frozen copy once transferred (or untransferred), otherwise as it is now. */
    public static function for(PayrollEmployee $row): array
    {
        $saved = $row->payslip_snapshot;
        if ($row->keepsPaidAmounts() && is_array($saved) && ($saved['version'] ?? null) === self::VERSION) {
            // Copies saved before the Salary column: its fixed amounts come from the salary's own lines (kept as paid).
            return $saved + ['salary' => self::salary($row)];
        }

        return self::build($row);
    }

    public static function build(PayrollEmployee $row): array
    {
        $row->loadMissing(['employee.company', 'employee.department', 'run.period', 'items']);
        $employee = $row->employee;
        $period = optional($row->run)->period;
        $periodDate = $period ? Carbon::parse($period->start_date) : null;
        $settings = app(\App\Repositories\SettingRepository::class)->all();
        $items = $row->items;

        $treatment = function ($item) {
            return $item->meta['pay_treatment'] ?? ($item->component_type === PayrollConstants::COMPONENT_DEDUCTION ? PayrollConstants::TREATMENT_EMPLOYEE_DEDUCTION
                : ($item->component_type === PayrollConstants::COMPONENT_EARNING ? PayrollConstants::TREATMENT_EARNING : PayrollConstants::TREATMENT_COMPANY_COST));
        };
        // Statutory contributions: employee PF / ESIC plus everything charged to CTC.
        $isContribution = function ($item) use ($treatment) {
            return $treatment($item) === PayrollConstants::TREATMENT_CTC_DEDUCTION
                || in_array($item->meta['formula'] ?? '', [PayrollConstants::FORMULA_EMPLOYEE_PF, PayrollConstants::FORMULA_EMPLOYEE_ESIC], true);
        };
        // Only what this salary has: a line with no amount (no PF, no ESIC, no TDS…) is not shown.
        $hasAmount = function ($item) {
            return abs((float) $item->amount) >= 0.01;
        };
        $line = function ($item) {
            return ['name' => (string) $item->component_name, 'note' => $item->meta['note'] ?? null, 'amount' => round((float) $item->amount, 2)];
        };
        $cutFor = function (string $formula) use ($items) {
            return (float) $items->filter(function ($item) use ($formula) {
                return ($item->meta['formula'] ?? '') === $formula;
            })->sum('amount') >= 0.01;
        };

        // Basic, DA, earning heads and Other as earned this month (days and leave pay already in them).
        $earnedParts = $row->payslipEarnings();
        // On the payslip only Basic and DA have their own line; every other Add head is inside Other
        // (whatever the head master says). Other keeps each head it is made of, for a detailed payslip.
        $heads = SalaryHead::withTrashed()->get()->keyBy(function (SalaryHead $head) {
            return $head->variable();
        });
        $byName = $heads->keyBy('name');
        $headName = function (string $key, string $fallback) use ($heads) {
            return optional($heads->get($key))->name ?: $fallback;
        };
        $earned = $earnedParts['earned'];
        $otherParts = [];
        foreach ($earned as $key => $amount) {
            if (in_array($key, [SalaryHead::BASIC, SalaryHead::DA], true)) {
                continue;
            }
            if ($key === SalaryHead::OTHER) {
                foreach ($earnedParts['other_lines'] ?? [] as [$name, $partAmount]) {
                    $otherParts[] = [$name, $partAmount, optional($byName->get($name))->sequence ?? 9999];
                }
                if (! ($earnedParts['other_lines'] ?? [])) {
                    $otherParts[] = [$headName($key, 'Other'), $amount, optional($heads->get($key))->sequence ?? 9999];
                }
            } else {
                $otherParts[] = [$headName($key, $earnedParts['names'][$key] ?? $key), $amount, optional($heads->get($key))->sequence ?? 9999];
            }
        }
        usort($otherParts, function ($a, $b) {
            return $a[2] <=> $b[2];
        });
        $earnings = [];
        foreach ([SalaryHead::BASIC => 'Basic', SalaryHead::DA => 'DA'] as $key => $fallback) {
            if (abs($earned[$key] ?? 0) >= 0.01) {
                $earnings[] = ['name' => $headName($key, $fallback), 'note' => null, 'amount' => round((float) $earned[$key], 2), 'parts' => []];
            }
        }
        $otherTotal = round((float) array_sum(array_column($otherParts, 1)), 2);
        if (abs($otherTotal) >= 0.01) {
            $earnings[] = ['name' => $headName(SalaryHead::OTHER, 'Other'), 'note' => null, 'amount' => $otherTotal, 'parts' => self::parts($otherParts)];
        }
        $extraEarnings = $items->filter(function ($item) use ($treatment, $earnedParts) {
            return $treatment($item) === PayrollConstants::TREATMENT_EARNING && ! in_array($item->id, $earnedParts['folded'], true);
        })->filter($hasAmount);
        foreach ($extraEarnings as $item) {
            $earnings[] = $line($item);
        }

        $contributions = $items->filter($isContribution)->filter($hasAmount)->map($line)->values()->all();

        // Unpaid days are already out of the earnings, so not listed again as deductions.
        $deductions = $items->filter(function ($item) use ($treatment, $isContribution, $earnedParts) {
            return $treatment($item) === PayrollConstants::TREATMENT_EMPLOYEE_DEDUCTION && ! $isContribution($item) && ! in_array($item->id, $earnedParts['folded'], true);
        });
        // Advance (loan) and the Deduct heads added in the head master go into Other Expense (whatever the
        // head master says); TDS and the like keep their own line. Other Expense keeps each head, for a detailed payslip.
        $otherExpense = $headName(SalaryHead::OTHER_EXPENSE, 'Other Expense');
        $deductionLines = $deductions->groupBy(function ($item) use ($otherExpense) {
            $formula = (string) ($item->meta['formula'] ?? '');

            $inOther = in_array($formula, [SalaryHead::OTHER_EXPENSE, SalaryHead::LOAN_AMOUNT], true) || strpos($formula, SalaryHead::VARIABLE_PREFIX) === 0;

            return $inOther ? $otherExpense : $item->component_name;
        })->map(function ($group, $name) use ($heads) {
            $single = $group->count() === 1 && $group->first()->component_name === $name;
            $formula = $single ? ($group->first()->meta['formula'] ?? '') : SalaryHead::OTHER_EXPENSE;
            $head = $heads->get($formula);

            // Other Expense keeps the heads it is made of, for a detailed payslip.
            $parts = $single ? [] : self::parts($group->map(function ($item) use ($heads) {
                $partHead = $heads->get($item->meta['formula'] ?? '');

                return [$partHead ? $partHead->name : $item->component_name, (float) $item->amount, $partHead ? $partHead->sequence : 9999];
            })->sortBy(function ($part) {
                return $part[2];
            })->values()->all());

            return [
                'name' => $head ? $head->name : $name,
                'note' => $single ? ($group->first()->meta['note'] ?? null) : null,
                'amount' => round((float) $group->sum('amount'), 2),
                'sequence' => $head ? $head->sequence : 9999,
                'parts' => $parts,
            ];
        })->filter(function ($deduction) {
            return abs($deduction['amount']) >= 0.01;
        })->sortBy('sequence')->values()->all();

        // Totals are lettered by the sections shown: A earnings, then B / C when there are any.
        $letters = ['earnings' => 'A'];
        $next = 'B';
        if ($contributions) {
            $letters['contributions'] = $next++;
        }
        if ($deductionLines) {
            $letters['deductions'] = $next++;
        }

        // Days stored on the salary row win; older rows fall back to the deduction line's details.
        $basisItem = $items->firstWhere('component_name', PayrollEmployee::ATTENDANCE_DEDUCTION) ?: $items->firstWhere('component_name', PayrollEmployee::BEFORE_JOINING);
        $basis = $basisItem ? ($basisItem->meta ?: []) : [];
        $monthDays = config('payroll.payroll_rules.salary_day_basis', 'working') === 'calendar' && $periodDate ? $periodDate->daysInMonth : null;
        $salaryDays = (float) ($basis['salary_days'] ?? $monthDays ?? ($row->working_days ?? ($basis['working_days'] ?? 0)));
        $preJoining = (float) ($basis['pre_joining_unpaid_days'] ?? 0);
        $unpaidDays = (float) ($row->lop_days ?? ($basis['unpaid_days'] ?? 0));
        $payableDays = (float) ($row->payable_days ?? max(0, $salaryDays - $unpaidDays));

        return [
            'version' => self::VERSION,
            'company' => ($settings['report_company_name'] ?? null) ?: (optional(optional($employee)->company)->name ?: config('payroll_reports.company.name')),
            'period' => $periodDate ? strtoupper($periodDate->format('M Y')) : optional($period)->period_key,
            'employee' => [
                'code' => optional($employee)->employee_code,
                'name' => optional($employee)->name,
                'payment_mode' => PayrollConstants::paymentModeOptions()[(int) (optional($employee)->payment_mode ?: PayrollConstants::PAYMENT_BANK)] ?? null,
                'designation' => optional($employee)->designation,
                'department' => optional(optional($employee)->department)->name,
                'pf_number' => optional($employee)->pf_member_id,
                'uan' => optional($employee)->uan_number,
                'esic_ip' => optional($employee)->esic_ip_number,
                'pan' => optional($employee)->pan_number,
                'bank' => optional($employee)->bank_name,
                'account' => optional($employee)->bank_account_number,
                'ifsc' => optional($employee)->bank_ifsc,
            ],
            'has_pf' => $cutFor(PayrollConstants::FORMULA_EMPLOYEE_PF),
            'has_esic' => $cutFor(PayrollConstants::FORMULA_EMPLOYEE_ESIC),
            'days' => [
                'month' => $salaryDays,
                'before_joining' => $preJoining,
                'leave' => $row->leaveDaysByType(),
                'absent' => max(0, $unpaidDays - $preJoining),
                'paid' => $payableDays,
            ],
            'earnings' => $earnings,
            'salary' => self::salary($row),
            'total_earnings' => round($earnedParts['total'] + (float) $extraEarnings->sum('amount'), 2),
            'contributions' => $contributions,
            'total_contributions' => round((float) collect($contributions)->sum('amount'), 2),
            'deductions' => $deductionLines,
            'total_deductions' => round((float) $deductions->sum('amount'), 2),
            'letters' => $letters,
            'round_off' => round((float) $row->round_off, 2),
            'net_pay' => round((float) $row->net_pay, 2),
            'net_in_words' => AmountInWords::payslip($row->net_pay),
            'currency' => optional(optional($employee)->company)->currency ?: 'INR',
        ];
    }

    /**
     * The Salary column: the same heads as Earnings, with the fixed monthly amount of each (not what was
     * earned for the days): Basic, DA, Other (with the heads inside it, for a detailed payslip), and the
     * other earning lines (bonus, arrears…), which have no fixed amount.
     */
    private static function salary(PayrollEmployee $row): array
    {
        $row->loadMissing('items');
        $parts = $row->payslipEarnings();
        $earned = $parts['earned'];
        $monthly = $parts['monthly'];
        $heads = SalaryHead::withTrashed()->get()->keyBy(function (SalaryHead $head) {
            return $head->variable();
        });
        $name = function (string $key, string $fallback) use ($heads) {
            return optional($heads->get($key))->name ?: $fallback;
        };
        $lines = [];
        foreach ([SalaryHead::BASIC => 'Basic', SalaryHead::DA => 'DA'] as $key => $fallback) {
            if (abs($earned[$key] ?? 0) >= 0.01) {
                $lines[] = ['name' => $name($key, $fallback), 'note' => null, 'amount' => round((float) ($monthly[$key] ?? 0), 2), 'parts' => []];
            }
        }
        // Every other Add head is inside Other, as in Earnings.
        $inside = [];
        foreach (($parts['other_monthly'] ?? []) as $key => $amount) {
            $inside[$key] = (float) $amount;
        }
        foreach ($monthly as $key => $amount) {
            if (! in_array($key, [SalaryHead::BASIC, SalaryHead::DA, SalaryHead::OTHER], true)) {
                $inside[$key] = ($inside[$key] ?? 0) + (float) $amount;
            }
        }
        $otherEarned = array_sum(array_diff_key($earned, array_flip([SalaryHead::BASIC, SalaryHead::DA])));
        if (abs($otherEarned) >= 0.01) {
            uksort($inside, function ($a, $b) use ($heads) {
                return [optional($heads->get($a))->sequence ?? 9999, $a] <=> [optional($heads->get($b))->sequence ?? 9999, $b];
            });
            $lines[] = ['name' => $name(SalaryHead::OTHER, 'Other'), 'note' => null, 'amount' => round(array_sum($inside), 2),
                'parts' => self::parts(array_map(function ($key) use ($inside, $name) {
                    return [$name($key, $key), $inside[$key]];
                }, array_keys($inside)))];
        }
        foreach ($row->items as $item) {
            $earning = ($item->meta['pay_treatment'] ?? ($item->component_type === PayrollConstants::COMPONENT_EARNING ? PayrollConstants::TREATMENT_EARNING : null)) === PayrollConstants::TREATMENT_EARNING;
            if ($earning && ! in_array($item->id, $parts['folded'], true) && abs((float) $item->amount) >= 0.01) {
                $lines[] = ['name' => (string) $item->component_name, 'note' => null, 'amount' => null, 'parts' => []];
            }
        }

        return ['lines' => $lines, 'total' => round((float) collect($lines)->sum('amount'), 2)];
    }

    /** [[name, amount, …], …] as payslip lines, leaving out those with no amount. */
    private static function parts(array $parts): array
    {
        $lines = [];
        foreach ($parts as $part) {
            if (abs((float) $part[1]) >= 0.01) {
                $lines[] = ['name' => (string) $part[0], 'amount' => round((float) $part[1], 2)];
            }
        }

        return $lines;
    }
}
