<?php

namespace App\Reports\Datasets;

use App\Reports\ReportDataset;
use Illuminate\Support\Collection;

/**
 * EPF contribution statement in the shape of the EPFO ECR: UAN, wages and
 * shares per member per month. EPS share uses the pension wage ceiling and
 * rate from config/payroll_reports.php.
 */
class PfStatementDataset extends SalaryRegisterDataset
{
    public function key(): string
    {
        return 'pf_statement';
    }

    public function label(): string
    {
        return 'PF Statement (ECR)';
    }

    public function description(): string
    {
        return 'EPF wages and shares per employee per month — UAN, EPF/EPS/EDLI wages, employee share, EPS, employer difference, NCP days.';
    }

    public function icon(): string
    {
        return 'ti ti-building-bank';
    }

    public function category(): string
    {
        return 'Statutory';
    }

    public function filters(): array
    {
        return ['department', 'employee', 'employee_status', 'salary_status'];
    }

    public function columns(): array
    {
        return [
            'month' => self::col('Month', 'month', true, 'Salary'),
            'uan_number' => self::col('UAN', 'text', true),
            'pf_member_id' => self::col('PF Member ID'),
            'employee_code' => self::col('Emp. Code', 'text', true),
            'employee_name' => self::col('Member Name', 'text', true),
            'department' => self::col('Department'),
            'gross_wages' => self::col('Gross Wages', 'money', true, 'Wages'),
            'epf_wages' => self::col('EPF Wages', 'money', true, 'Wages'),
            'eps_wages' => self::col('EPS Wages', 'money', true, 'Wages'),
            'edli_wages' => self::col('EDLI Wages', 'money', true, 'Wages'),
            'ee_share' => self::col('EPF Contribution (EE share)', 'money', true, 'Contribution'),
            'eps_share' => self::col('EPS Contribution', 'money', true, 'Contribution'),
            'er_share' => self::col('EPF-EPS Difference (ER share)', 'money', true, 'Contribution'),
            'employer_total' => self::col('Employer Total', 'money', false, 'Contribution'),
            'total_remittance' => self::col('Total Remittance', 'money', false, 'Contribution'),
            'ncp_days' => self::col('NCP Days', 'days', true, 'Days'),
            'salary_status' => self::col('Status', 'text', false, 'Status'),
        ];
    }

    public function rows(array $params): Collection
    {
        $ceiling = (float) config('payroll_reports.pf.eps_wage_ceiling', 15000);
        $epsRate = (float) config('payroll_reports.pf.eps_rate', 0.0833);
        $rows = collect();

        $query = $this->baseQuery($params)->where('pe.pf_applicable_snapshot', true);
        $this->eachChunk($query, function ($chunk, $items) use ($rows, $ceiling, $epsRate) {
            foreach ($chunk as $row) {
                $rowItems = $items->get($row->id, collect());
                $employeePf = $rowItems->firstWhere('component_name', 'Employee PF');
                if (! $employeePf || (float) $employeePf->amount <= 0) {
                    continue;
                }

                $base = $this->makeRow($row, $rowItems);
                $meta = json_decode($employeePf->meta ?: '{}', true) ?: [];
                // Same EPF wages as the ECR file (a PF rule changed in the month counts each part by days).
                $epfWages = round(\App\Support\PfEcrFile::epfWages($meta), 0);
                $epsWages = min($epfWages, $ceiling);
                $employerPf = (float) optional($rowItems->firstWhere('component_name', 'Employer PF'))->amount
                    + (float) optional($rowItems->firstWhere('component_name', 'Employer Pension'))->amount;
                $epsShare = round($epsWages * $epsRate, 0);
                $eeShare = round((float) $employeePf->amount, 0);
                $employerTotal = round($employerPf, 0);

                $rows->push([
                    'month' => $base['month'],
                    'uan_number' => $base['uan_number'],
                    'pf_member_id' => $base['pf_member_id'],
                    'employee_code' => $base['employee_code'],
                    'employee_name' => $base['employee_name'],
                    'department' => $base['department'],
                    'gross_wages' => round($base['earned_gross'], 0),
                    'epf_wages' => $epfWages,
                    'eps_wages' => $epsWages,
                    'edli_wages' => $epsWages,
                    'ee_share' => $eeShare,
                    'eps_share' => $epsShare,
                    'er_share' => max(0, $employerTotal - $epsShare),
                    'employer_total' => $employerTotal,
                    'total_remittance' => $eeShare + $employerTotal,
                    'ncp_days' => $base['lop_days'],
                    'salary_status' => $base['salary_status'],
                ]);
            }
        });

        return $rows;
    }
}
