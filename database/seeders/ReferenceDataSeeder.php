<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Masters the payroll needs before anything else: branding settings, salary treatments,
 * wage bases, statutory PF / ESIC rules, the leave pay rule, payroll formula
 * components and Professional Tax slabs.
 * A table that already has rows is left as it is, so it is safe to run again.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run()
    {
        $now = now();
        foreach ($this->rows() as $table => $rows) {
            if (DB::table($table)->exists()) {
                continue;
            }
            DB::table($table)->insert(array_map(function (array $row) use ($now) {
                return $row + ['created_at' => $now, 'updated_at' => $now];
            }, $rows));
        }
        Cache::forget('app_settings');
    }

    private function rows(): array
    {
        // PT slabs start with the current month, so months already paid are not changed.
        $thisMonth = now()->startOfMonth()->toDateString();

        return [
            'settings' => [
                ['id' => 1, 'key' => 'app_name', 'value' => 'Shree Baidyanath Ayurved Bhawan Pvt. Ltd. Jhansi', 'type' => 'string'],
                ['id' => 2, 'key' => 'logo_path', 'value' => 'brand/baidyanath-logo.png', 'type' => 'string'],
                ['id' => 3, 'key' => 'accent_color', 'value' => '#d93d2f', 'type' => 'string'],
            ],
            'salary_treatments' => [
                ['id' => 1, 'code' => 'earning', 'name' => 'Add to Gross / Earnings', 'effect' => 'earning', 'status' => 1],
                ['id' => 2, 'code' => 'employee_deduction', 'name' => 'Deduct from Employee Pay', 'effect' => 'employee_deduction', 'status' => 1],
                ['id' => 3, 'code' => 'ctc_deduction', 'name' => 'Deduct from CTC / Net Pay', 'effect' => 'ctc_deduction', 'status' => 1],
                ['id' => 4, 'code' => 'company_cost_only', 'name' => 'Company Cost Only', 'effect' => 'company_cost_only', 'status' => 1],
            ],
            'wage_bases' => [
                ['id' => 1, 'code' => 'basic_da', 'name' => 'Basic + DA', 'parts' => '["basic", "da"]', 'status' => 1],
                ['id' => 2, 'code' => 'gross', 'name' => 'Gross', 'parts' => '["gross"]', 'status' => 1],
                ['id' => 3, 'code' => 'ctc', 'name' => 'Total CTC', 'parts' => '["ctc"]', 'status' => 1],
            ],
            'statutory_payroll_rules' => [
                ['id' => 1, 'rule_type' => 'pf', 'name' => 'PF old wage ceiling', 'effective_from' => '2000-01-01', 'effective_to' => '2026-09-16', 'wage_basis' => 'basic_da', 'wage_basis_id' => 1, 'wage_ceiling' => '15000.00', 'employee_rate' => '0.120000', 'employer_rate' => '0.120000', 'pension_rate' => '0.000000', 'status' => 1],
                ['id' => 2, 'rule_type' => 'pf', 'name' => 'PF current wage ceiling', 'effective_from' => '2026-09-17', 'effective_to' => null, 'wage_basis' => 'basic_da', 'wage_basis_id' => 1, 'wage_ceiling' => '25000.00', 'employee_rate' => '0.120000', 'employer_rate' => '0.120000', 'pension_rate' => '0.000000', 'status' => 1],
                ['id' => 3, 'rule_type' => 'esic', 'name' => 'ESIC wage ceiling', 'effective_from' => '2000-01-01', 'effective_to' => null, 'wage_basis' => 'basic_da', 'wage_basis_id' => 1, 'wage_ceiling' => '21000.00', 'employee_rate' => '0.007500', 'employer_rate' => '0.032500', 'pension_rate' => '0.000000', 'status' => 1],
                ['id' => 4, 'rule_type' => 'pf', 'name' => 'PF on full Basic + DA', 'effective_from' => '2000-01-01', 'effective_to' => null, 'wage_basis' => 'basic_da', 'wage_basis_id' => 1, 'wage_ceiling' => '0.00', 'employee_rate' => '0.120000', 'employer_rate' => '0.120000', 'pension_rate' => '0.000000', 'status' => 1],
                ['id' => 5, 'rule_type' => 'pf', 'name' => 'PF on full CTC', 'effective_from' => '2000-01-01', 'effective_to' => null, 'wage_basis' => 'ctc', 'wage_basis_id' => 3, 'wage_ceiling' => '0.00', 'employee_rate' => '0.120000', 'employer_rate' => '0.120000', 'pension_rate' => '0.000000', 'status' => 1],
            ],
            'leave_pay_rules' => [
                ['id' => 1, 'name' => 'Leave on 26 days (Basic + DA)', 'day_basis' => 26, 'wage_basis_id' => 1, 'effective_from' => '2000-01-01', 'effective_to' => null, 'status' => 1],
            ],
            'payroll_components' => [
                ['id' => 1, 'code' => 'basic', 'name' => 'Basic', 'component_type' => 'earning', 'pay_treatment' => 'earning', 'salary_treatment_id' => 1, 'calculation_type' => 'formula', 'formula' => 'basic', 'amount' => '0.00', 'sequence' => 10, 'is_active' => 1, 'meta' => null],
                ['id' => 2, 'code' => 'other', 'name' => 'Other', 'component_type' => 'earning', 'pay_treatment' => 'earning', 'salary_treatment_id' => 1, 'calculation_type' => 'formula', 'formula' => 'other', 'amount' => '0.00', 'sequence' => 30, 'is_active' => 1, 'meta' => null],
                ['id' => 3, 'code' => 'allowance', 'name' => 'Allowance', 'component_type' => 'earning', 'pay_treatment' => 'earning', 'salary_treatment_id' => 1, 'calculation_type' => 'formula', 'formula' => 'allowance', 'amount' => '0.00', 'sequence' => 30, 'is_active' => 0, 'meta' => null],
                ['id' => 4, 'code' => 'employee_pf', 'name' => 'Employee PF', 'component_type' => 'deduction', 'pay_treatment' => 'employee_deduction', 'salary_treatment_id' => 2, 'calculation_type' => 'formula', 'formula' => 'employee_pf_amount', 'amount' => '0.00', 'sequence' => 110, 'is_active' => 1, 'meta' => null],
                ['id' => 5, 'code' => 'employee_esic', 'name' => 'Employee ESIC', 'component_type' => 'deduction', 'pay_treatment' => 'employee_deduction', 'salary_treatment_id' => 2, 'calculation_type' => 'formula', 'formula' => 'employee_esic_amount', 'amount' => '0.00', 'sequence' => 120, 'is_active' => 1, 'meta' => null],
                ['id' => 6, 'code' => 'fixed_deduction', 'name' => 'Loan Amount', 'component_type' => 'deduction', 'pay_treatment' => 'employee_deduction', 'salary_treatment_id' => 2, 'calculation_type' => 'formula', 'formula' => 'loan_amount', 'amount' => '0.00', 'sequence' => 130, 'is_active' => 1, 'meta' => null],
                ['id' => 7, 'code' => 'leave_attendance_deduction', 'name' => 'Leave/Attendance Deduction', 'component_type' => 'deduction', 'pay_treatment' => 'employee_deduction', 'salary_treatment_id' => 2, 'calculation_type' => 'formula', 'formula' => 'per_day_salary * (unpaid_days - pre_joining_unpaid_days)', 'amount' => '0.00', 'sequence' => 140, 'is_active' => 1, 'meta' => null],
                ['id' => 8, 'code' => 'income_tax_tds', 'name' => 'Income Tax TDS', 'component_type' => 'deduction', 'pay_treatment' => 'employee_deduction', 'salary_treatment_id' => 2, 'calculation_type' => 'formula', 'formula' => 'monthly_tax', 'amount' => '0.00', 'sequence' => 150, 'is_active' => 1, 'meta' => null],
                ['id' => 9, 'code' => 'employer_pf', 'name' => 'Employer PF', 'component_type' => 'contribution', 'pay_treatment' => 'company_cost_only', 'salary_treatment_id' => 4, 'calculation_type' => 'formula', 'formula' => 'employer_pf_amount', 'amount' => '0.00', 'sequence' => 210, 'is_active' => 1, 'meta' => null],
                ['id' => 10, 'code' => 'employer_pension', 'name' => 'Employer Pension', 'component_type' => 'contribution', 'pay_treatment' => 'company_cost_only', 'salary_treatment_id' => 4, 'calculation_type' => 'formula', 'formula' => 'employer_pension_amount', 'amount' => '0.00', 'sequence' => 220, 'is_active' => 0, 'meta' => null],
                ['id' => 11, 'code' => 'employer_esic', 'name' => 'Employer ESIC', 'component_type' => 'contribution', 'pay_treatment' => 'company_cost_only', 'salary_treatment_id' => 4, 'calculation_type' => 'formula', 'formula' => 'employer_esic_amount', 'amount' => '0.00', 'sequence' => 230, 'is_active' => 1, 'meta' => null],
                ['id' => 12, 'code' => 'gratuity', 'name' => 'Gratuity Provision', 'component_type' => 'provision', 'pay_treatment' => 'company_cost_only', 'salary_treatment_id' => 4, 'calculation_type' => 'formula', 'formula' => 'basic * earned_ratio * gratuity_rate', 'amount' => '0.00', 'sequence' => 310, 'is_active' => 1, 'meta' => null],
                ['id' => 13, 'code' => 'bonus', 'name' => 'Bonus Provision', 'component_type' => 'provision', 'pay_treatment' => 'company_cost_only', 'salary_treatment_id' => 4, 'calculation_type' => 'formula', 'formula' => 'iflte(gross, bonus_gross_ceiling, min(basic, bonus_wage_ceiling) * earned_ratio * bonus_rate, 0)', 'amount' => '0.00', 'sequence' => 320, 'is_active' => 1, 'meta' => null],
                ['id' => 14, 'code' => 'da', 'name' => 'DA', 'component_type' => 'earning', 'pay_treatment' => 'earning', 'salary_treatment_id' => 1, 'calculation_type' => 'formula', 'formula' => 'da', 'amount' => '0.00', 'sequence' => 20, 'is_active' => 1, 'meta' => null],
                ['id' => 15, 'code' => 'other_expense', 'name' => 'Other Expense', 'component_type' => 'deduction', 'pay_treatment' => 'employee_deduction', 'salary_treatment_id' => 2, 'calculation_type' => 'formula', 'formula' => 'other_expense', 'amount' => '0.00', 'sequence' => 135, 'is_active' => 1, 'meta' => null],
                ['id' => 16, 'code' => 'before_joining_deduction', 'name' => 'Before Joining Days (Not Payable)', 'component_type' => 'deduction', 'pay_treatment' => 'employee_deduction', 'salary_treatment_id' => 2, 'calculation_type' => 'formula', 'formula' => 'per_day_salary * pre_joining_unpaid_days', 'amount' => '0.00', 'sequence' => 138, 'is_active' => 1, 'meta' => null],
                ['id' => 23, 'code' => 'leave_pay_difference', 'name' => 'Leave Pay (leave-day rate)', 'component_type' => 'earning', 'pay_treatment' => 'earning', 'salary_treatment_id' => 1, 'calculation_type' => 'formula', 'formula' => 'max(0, paid_leave_days * (leave_pay_wage / leave_day_basis - leave_pay_wage / salary_days))', 'amount' => '0.00', 'sequence' => 80, 'is_active' => 1, 'meta' => null],
                ['id' => 24, 'code' => 'professional_tax', 'name' => 'Professional Tax', 'component_type' => 'deduction', 'pay_treatment' => 'employee_deduction', 'salary_treatment_id' => null, 'calculation_type' => 'formula', 'formula' => 'professional_tax', 'amount' => '0.00', 'sequence' => 125, 'is_active' => 1, 'meta' => null],
            ],
            'professional_tax_slabs' => [
                ['id' => 1, 'state' => 'MH', 'gender' => null, 'min_gross' => '0.00', 'max_gross' => '7500.00', 'monthly_amount' => '0.00', 'special_month' => null, 'special_amount' => null, 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 2, 'state' => 'MH', 'gender' => null, 'min_gross' => '7500.01', 'max_gross' => '10000.00', 'monthly_amount' => '175.00', 'special_month' => null, 'special_amount' => null, 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 3, 'state' => 'MH', 'gender' => null, 'min_gross' => '10000.01', 'max_gross' => null, 'monthly_amount' => '200.00', 'special_month' => 2, 'special_amount' => '300.00', 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 4, 'state' => 'MH', 'gender' => 2, 'min_gross' => '0.00', 'max_gross' => '25000.00', 'monthly_amount' => '0.00', 'special_month' => null, 'special_amount' => null, 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 5, 'state' => 'MH', 'gender' => 2, 'min_gross' => '25000.01', 'max_gross' => null, 'monthly_amount' => '200.00', 'special_month' => 2, 'special_amount' => '300.00', 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 6, 'state' => 'WB', 'gender' => null, 'min_gross' => '0.00', 'max_gross' => '10000.00', 'monthly_amount' => '0.00', 'special_month' => null, 'special_amount' => null, 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 7, 'state' => 'WB', 'gender' => null, 'min_gross' => '10000.01', 'max_gross' => '15000.00', 'monthly_amount' => '110.00', 'special_month' => null, 'special_amount' => null, 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 8, 'state' => 'WB', 'gender' => null, 'min_gross' => '15000.01', 'max_gross' => '25000.00', 'monthly_amount' => '130.00', 'special_month' => null, 'special_amount' => null, 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 9, 'state' => 'WB', 'gender' => null, 'min_gross' => '25000.01', 'max_gross' => '40000.00', 'monthly_amount' => '150.00', 'special_month' => null, 'special_amount' => null, 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 10, 'state' => 'WB', 'gender' => null, 'min_gross' => '40000.01', 'max_gross' => null, 'monthly_amount' => '200.00', 'special_month' => null, 'special_amount' => null, 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 11, 'state' => 'BR', 'gender' => null, 'min_gross' => '0.00', 'max_gross' => '25000.00', 'monthly_amount' => '0.00', 'special_month' => null, 'special_amount' => null, 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 12, 'state' => 'BR', 'gender' => null, 'min_gross' => '25000.01', 'max_gross' => '41666.67', 'monthly_amount' => '83.00', 'special_month' => 2, 'special_amount' => '87.00', 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 13, 'state' => 'BR', 'gender' => null, 'min_gross' => '41666.68', 'max_gross' => '83333.33', 'monthly_amount' => '167.00', 'special_month' => 2, 'special_amount' => '163.00', 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
                ['id' => 14, 'state' => 'BR', 'gender' => null, 'min_gross' => '83333.34', 'max_gross' => null, 'monthly_amount' => '208.00', 'special_month' => 2, 'special_amount' => '212.00', 'effective_from' => $thisMonth, 'effective_to' => null, 'status' => 1],
            ],
        ];
    }
}
