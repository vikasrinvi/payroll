<?php

namespace App\Support;

use App\Models\PayrollEmployee;
use App\Models\PayrollRun;
use Carbon\Carbon;

/**
 * EPFO ECR 2.0 text file of a run: one line per PF member, the 11 fields joined by #~#:
 * UAN, name, gross wages, EPF wages, EPS wages, EDLI wages, EE share, EPS share,
 * ER share (EPF difference), NCP days, refund of advances. Amounts in whole rupees.
 *
 * Employer PF is one 12% line here, so it is split as EPFO wants it: EPS = 8.33% of
 * EPF wages up to 15,000 (none from age 58), the rest is the employer's EPF share.
 * Members without a UAN are left out and listed.
 */
class PfEcrFile
{
    public const SEPARATOR = '#~#';

    public const HEADINGS = ['UAN', 'Member Name', 'Gross Wages', 'EPF Wages', 'EPS Wages', 'EDLI Wages',
        'EPF Contribution (EE)', 'EPS Contribution', 'EPF EPS Difference (ER)', 'NCP Days', 'Refund of Advances'];

    /**
     * @return array{lines: array, skipped: array, drafts: int, totals: array}
     */
    /**
     * EPF wages of the month. One PF rule all month: its PF wage. Rule changed in the month (segments by
     * days): each part's wage that its PF was cut on (part PF ÷ rate), added up — so 15,000 till the 16th and
     * 25,000 from the 17th give 8,000 + 11,666.67 = 19,666.67, not the last part's 25,000, and the EE share
     * stays 12% of the EPF wages as EPFO checks.
     */
    public static function epfWages(array $meta): float
    {
        $segments = $meta['segments'] ?? [];
        if (count($segments) > 1) {
            $wages = 0.0;
            foreach ($segments as $segment) {
                $rate = (float) ($segment['employee_rate'] ?? 0);
                if ($rate > 0) {
                    $wages += (float) ($segment['employee_amount'] ?? 0) / $rate;
                }
            }
            if ($wages > 0) {
                return $wages;
            }
        }

        return (float) ($meta['pf_wage'] ?? 0);
    }

    public static function build(PayrollRun $run): array
    {
        $run->loadMissing('period');
        $monthEnd = Carbon::createFromFormat('Y-m', $run->period->period_key)->endOfMonth();
        $rules = config('payroll.payroll_rules.pf_ecr');
        $lines = [];
        $skipped = [];
        $drafts = 0;
        $totals = array_fill_keys(['gross', 'epf_wages', 'eps_wages', 'edli_wages', 'ee', 'eps', 'er'], 0);

        foreach (PayrollEmployee::ofRunInSerialOrder($run->id, ['employee', 'items']) as $row) {
            $employee = $row->employee;
            $employeePf = $row->items->first(function ($item) {
                return ($item->meta['formula'] ?? '') === 'employee_pf_amount';
            });
            if (! $employee || ! $employeePf || (float) $employeePf->amount <= 0) {
                continue;
            }
            if (! $employee->uan_number) {
                $skipped[] = $employee->employee_code . ' - ' . $employee->name;
                continue;
            }
            if ((int) $row->status !== PayrollConstants::PAYROLL_PAID) {
                $drafts++;
            }

            $employerPf = (float) $row->items->filter(function ($item) {
                return in_array($item->meta['formula'] ?? '', ['employer_pf_amount', 'employer_pension_amount'], true);
            })->sum('amount');
            $epfWages = self::epfWages($employeePf->meta ?? []);
            $pensionAge = $employee->date_of_birth && $employee->date_of_birth->copy()->addYears((int) $rules['eps_age_limit'])->lte($monthEnd);
            $epsWages = $pensionAge || $employee->eps_applicable === false ? 0.0 : min($epfWages, (float) $rules['eps_wage_ceiling']);
            $eps = min(round($epsWages * (float) $rules['eps_rate']), round($employerPf));
            $values = [
                'gross' => round($row->paidGross()),
                'epf_wages' => round($epfWages),
                'eps_wages' => round($epsWages),
                'edli_wages' => round(min($epfWages, (float) $rules['edli_wage_ceiling'])),
                'ee' => round((float) $employeePf->amount),
                'eps' => $eps,
                'er' => max(0, round($employerPf) - $eps),
            ];
            foreach ($values as $key => $value) {
                $totals[$key] += $value;
            }

            $lines[] = implode(self::SEPARATOR, array_merge(
                [$employee->uan_number, self::name($employee->name)],
                array_map(function ($value) {
                    return (string) (int) $value;
                }, array_values($values)),
                [(string) (int) round((float) $row->lop_days), '0']
            ));
        }

        return ['lines' => $lines, 'skipped' => $skipped, 'drafts' => $drafts, 'totals' => $totals];
    }

    /** Names as EPFO takes them: letters, spaces and dots only, in capitals. */
    private static function name(string $name): string
    {
        return strtoupper(trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z .]/', ' ', $name))));
    }
}
