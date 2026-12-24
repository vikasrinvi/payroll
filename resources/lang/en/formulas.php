<?php

// Plain words for the Formula Rules page: what each salary line does and what each formula word means.
return [
    'components' => [
        'basic' => 'Basic salary of the month (cut for absent / unpaid days by the line "Leave/Attendance Deduction").',
        'da' => 'DA (dearness allowance) from Salary Master.',
        'other' => 'Other allowance from Salary Master.',
        'head_hra' => 'HRA amount entered in Salary Master.',
        'head_conveyance' => 'Conveyance allowance entered in Salary Master.',
        'head_special_allowance' => 'Special allowance entered in Salary Master.',
        'head_cca' => 'City compensatory allowance entered in Salary Master.',
        'head_telephone_allowance' => 'Telephone allowance entered in Salary Master.',
        'head_performance_allowance' => 'Performance allowance entered in Salary Master.',
        'head_fuel_reimbursement' => 'Fuel reimbursement entered in Salary Master.',
        'head_colony' => 'House rent deduction entered in Salary Master.',
        'head_electricity_charges' => 'Electricity charges deduction entered in Salary Master.',
        'employee_pf' => "Employee's PF: as per the employee's PF type (no PF / 12% up to a limit / 12% with no limit).",
        'employee_esic' => "Employee's ESIC: 0.75% of gross, only for employees with ESIC and while gross is within the ESIC limit.",
        'fixed_deduction' => 'Loan instalment entered in Salary Master.',
        'other_expense' => 'Other expense deduction entered in Salary Master.',
        'before_joining_deduction' => 'Pay for the days of the month before the joining date is not given.',
        'leave_pay_difference' => 'Paid leave days are paid at the Leave Pay Rule parts (e.g. Basic + DA) ÷ 26 instead of ÷ days in the month: this line adds the difference.',
        'leave_attendance_deduction' => 'Pay for absent / unpaid leave (LOP) days is cut: per-day salary × unpaid days.',
        'income_tax_tds' => 'Income tax (TDS): the fixed TDS from Salary Master, or worked out from the tax slabs when TDS is Yes.',
        'employer_pf' => "Company's PF share (12%), same wage as the employee's PF. Paid by the company, not cut from salary.",
        'employer_esic' => "Company's ESIC share (3.25%). Paid by the company, not cut from salary.",
        'gratuity' => 'Gratuity set aside every month (company cost, not paid in salary).',
        'bonus' => 'Bonus set aside every month for employees within the bonus limit (company cost, not paid in salary).',
    ],

    'variables' => [
        'gross' => 'Gross salary', 'basic' => 'Basic', 'da' => 'DA', 'other' => 'Other allowance',
        'loan_amount' => 'Loan instalment', 'other_expense' => 'Other expense', 'hra' => 'HRA (old field)', 'allowance' => 'Allowance (old field)',
        'fixed_deduction' => 'Fixed deduction', 'per_day_salary' => 'Per-day salary', 'leave_day_basis' => 'Days a leave day is paid on (Leave Pay Rule, e.g. 26)', 'leave_pay_wage' => 'Salary parts paid at the leave-day rate (Leave Pay Rule, e.g. Basic + DA)', 'working_days' => 'Working days',
        'salary_days' => 'Days the month is paid on', 'days_present' => 'Days present', 'unpaid_days' => 'Unpaid (LOP) days',
        'paid_leave_days' => 'Paid leave days', 'pre_joining_unpaid_days' => 'Days before joining',
        'earned_ratio' => 'Part of the month earned (1 = full month)', 'earned_basic' => 'Basic earned', 'earned_da' => 'DA earned', 'earned_gross' => 'Gross earned',
        'pf_wage' => 'Wage PF is worked on', 'pf_basic_ceiling' => 'PF wage limit', 'employee_pf_rate' => 'Employee PF %', 'employer_pf_rate' => 'Company PF %',
        'employer_pension_rate' => 'Pension %', 'employee_pf_amount' => "Employee's PF", 'employer_pf_amount' => "Company's PF", 'employer_pension_amount' => 'Pension amount',
        'esic_wage' => 'Wage ESIC is worked on', 'esic_gross_ceiling' => 'ESIC gross limit', 'esic_employee_rate' => 'Employee ESIC %', 'esic_employer_rate' => 'Company ESIC %',
        'employee_esic_amount' => "Employee's ESIC", 'employer_esic_amount' => "Company's ESIC",
        'gratuity_rate' => 'Gratuity %', 'bonus_gross_ceiling' => 'Bonus gross limit', 'bonus_wage_ceiling' => 'Bonus wage limit', 'bonus_rate' => 'Bonus %',
        'monthly_tax' => 'Monthly TDS',
    ],

    'helpers' => [
        'min' => 'smaller of', 'max' => 'bigger of', 'round' => 'rounded',
        'iflte' => 'if ≤ then … else …', 'ifgte' => 'if ≥ then … else …', 'iflt' => 'if < then … else …', 'ifgt' => 'if > then … else …', 'ifeq' => 'if = then … else …',
    ],
];
