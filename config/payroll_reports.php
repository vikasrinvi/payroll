<?php

/*
 * Report builder settings and the ready-made reports shown as one-click cards.
 *
 * Period values may use tokens resolved on the day the report runs:
 *   @last_month, @month_before_last, @this_month, @fy_start_month, @last_fy_start_month,
 *   @last_fy_end_month, @fy_start, @month_start, @today, @this_year
 * Salary component columns are "c_" + the component name in snake case,
 * e.g. "Income Tax TDS" -> c_income_tax_tds.
 */
return [
    'pf' => [
        // EPS (pension) share = min(EPF wages, ceiling) x rate, the rest of the employer share goes to EPF.
        'eps_wage_ceiling' => 15000,
        'eps_rate' => 0.0833,
    ],

    'company' => [
        'name' => env('REPORT_COMPANY_NAME', 'Baidyanath'),
        'address' => env('REPORT_COMPANY_ADDRESS', 'Jhansi, Uttar Pradesh'),
    ],

    'quick_reports' => [
        'employee_360' => [
            'name' => 'Employee All Details',
            'description' => 'Salary, last month pay, money credited since joining, PF due vs deducted, EL balance, absences and increments — one line per employee.',
            'icon' => 'ti ti-id',
            'params' => ['dataset' => 'employee_overview', 'month_to' => '@last_month'],
        ],
        'department_people' => [
            'name' => 'Department Team Summary',
            'description' => 'Pick a department: each employee\'s salary, credited amount, leave balance and absences — with department totals.',
            'icon' => 'ti ti-users-group',
            'params' => [
                'dataset' => 'employee_overview', 'month_to' => '@last_month', 'group_by' => 'department',
                'columns' => ['employee_code', 'employee_name', 'department', 'designation', 'gross_monthly', 'month_status', 'month_net',
                    'credited_total', 'el_balance', 'leave_taken_year', 'month_absent', 'last_increment'],
            ],
        ],
        'monthly_salary_register' => [
            'name' => 'Employee Wise Monthly Salary Register',
            'description' => 'Last month salary of every employee with days, earnings, deductions and net pay.',
            'icon' => 'ti ti-receipt-2',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month',
                'columns' => ['employee_code', 'employee_name', 'department', 'payable_days', 'salary_days', 'lop_days',
                    'gross_monthly', 'basic_monthly', 'da_monthly', 'other_monthly', 'earned_gross', 'c_employee_pf', 'c_employee_esic', 'c_income_tax_tds', 'c_loan_amount',
                    'total_deductions', 'net_pay', 'salary_status'],
            ],
        ],
        'other_breakdown' => [
            'name' => 'Other Allowance Breakdown',
            'description' => 'Last month\'s Other for every employee: monthly (Salary Master) and earned, then each head inside Other the same way.',
            'icon' => 'ti ti-list-details',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month', 'column_order' => '1',
                // @other_heads: Other (monthly / earned) and every head inside Other from the Salary Head master.
                'columns' => ['employee_code', 'employee_name', 'department', 'payable_days', 'lop_days', '@other_heads'],
            ],
        ],
        'payment_advice' => [
            'name' => 'Bank / Payment Advice',
            'description' => 'Net pay to be credited for last month, department-wise with totals.',
            'icon' => 'ti ti-building-bank',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month',
                'columns' => ['employee_code', 'employee_name', 'department', 'bank_name', 'bank_account_number', 'bank_ifsc', 'net_pay', 'salary_status', 'transferred_on'],
                'group_by' => 'department',
            ],
        ],
        'department_cost' => [
            'name' => 'Department-wise Salary Cost',
            'description' => 'Headcount, gross, deductions, net pay and company cost per department for last month.',
            'icon' => 'ti ti-building-community',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month',
                'columns' => ['department', 'gross_monthly', 'earned_gross', 'total_deductions', 'net_pay', 'employer_cost', 'ctc'],
                'group_by' => 'department', 'mode' => 'summary', 'sort_by' => 'net_pay', 'sort_dir' => 'desc',
            ],
        ],
        'monthly_trend' => [
            'name' => 'Month-wise Salary Trend',
            'description' => 'Total salary cost month by month for this financial year.',
            'icon' => 'ti ti-chart-line',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@fy_start_month', 'month_to' => '@last_month',
                'columns' => ['month', 'earned_gross', 'total_deductions', 'net_pay', 'employer_cost', 'ctc'],
                'group_by' => 'month', 'mode' => 'summary',
            ],
        ],
        'pf_deducted' => [
            'name' => 'PF Deducted',
            'description' => 'Employees whose PF was cut from last month\'s salary, with PF wage and amount.',
            'icon' => 'ti ti-shield-check',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month',
                'columns' => ['employee_code', 'employee_name', 'department', 'employee_category', 'uan_number', 'earned_gross', 'pf_wage', 'c_employee_pf', 'net_pay'],
                'conditions' => [['column' => 'pf_deducted', 'op' => 'eq', 'value' => 'yes']],
            ],
        ],
        'pf_not_deducted' => [
            'name' => 'No PF Deducted',
            'description' => 'Employees whose last month\'s salary had no PF cut.',
            'icon' => 'ti ti-shield-off',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month',
                'columns' => ['employee_code', 'employee_name', 'department', 'employee_category', 'uan_number', 'earned_gross', 'net_pay'],
                'conditions' => [['column' => 'pf_deducted', 'op' => 'eq', 'value' => 'no']],
            ],
        ],
        'pf_stopped' => [
            'name' => 'PF Stopped',
            'description' => 'PF was cut the month before last but not last month (change the two months as needed).',
            'icon' => 'ti ti-arrows-diff',
            'params' => [
                'dataset' => 'pf_change', 'month_from' => '@month_before_last', 'month_to' => '@last_month',
                'conditions' => [['column' => 'pf_change', 'op' => 'eq', 'value' => \App\Reports\Datasets\PfChangeDataset::STOPPED]],
            ],
        ],
        'bank_wise' => [
            'name' => 'Bank-wise Transfer List',
            'description' => 'Bank transfer employees of last month, each bank (HDFC, ICICI…) together with its total.',
            'icon' => 'ti ti-building-bank',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month',
                'columns' => ['employee_code', 'employee_name', 'bank_group', 'bank_name', 'bank_account_number', 'bank_ifsc', 'net_pay', 'salary_status'],
                'conditions' => [['column' => 'payment_mode', 'op' => 'eq', 'value' => 'Bank transfer']],
                'group_by' => 'bank_group',
            ],
        ],
        'salary_status_month' => [
            'name' => 'Last Month Salary: Generated or Not',
            'description' => 'Every working employee under Not generated, Draft or Transferred for last month.',
            'icon' => 'ti ti-list-check',
            'params' => [
                'dataset' => 'employee_overview', 'month_to' => '@last_month', 'employee_status' => 'working', 'group_by' => 'month_status',
                'columns' => ['employee_code', 'employee_name', 'department', 'employee_category', 'gross_monthly', 'month_status', 'month_net'],
            ],
        ],
        'salary_not_generated' => [
            'name' => 'Salary Not Generated',
            'description' => 'Working employees with no salary made for last month.',
            'icon' => 'ti ti-alert-circle',
            'params' => [
                'dataset' => 'employee_overview', 'month_to' => '@last_month', 'employee_status' => 'working',
                'columns' => ['employee_code', 'employee_name', 'department', 'employee_category', 'joining_date', 'gross_monthly', 'month_status'],
                'conditions' => [['column' => 'month_status', 'op' => 'eq', 'value' => 'Not generated']],
            ],
        ],
        'category_wise' => [
            'name' => 'Category-wise Salary',
            'description' => 'Last month\'s salary of every employee under their Employee Category, with category totals.',
            'icon' => 'ti ti-category',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month', 'group_by' => 'employee_category',
                'columns' => ['employee_code', 'employee_name', 'department', 'employee_category', 'earned_gross', 'total_deductions', 'net_pay'],
            ],
        ],
        'arrears_given' => [
            'name' => 'Arrears Given',
            'description' => 'Employees paid arrears / incentive in last month\'s salary.',
            'icon' => 'ti ti-cash-plus',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month',
                'columns' => ['employee_code', 'employee_name', 'department', 'employee_category', 'earned_gross', 'arrears', 'net_pay'],
                'conditions' => [['column' => 'arrears', 'op' => 'gt', 'value' => '0']],
            ],
        ],
        'overpaid_recovery' => [
            'name' => 'Overpaid — Recover This Month',
            'description' => 'Employees paid too much in an earlier transferred salary, recovered from this month\'s salary.',
            'icon' => 'ti ti-cash-off',
            'params' => [
                'dataset' => 'salary_corrections', 'month_from' => '@this_month', 'month_to' => '@this_month',
                'conditions' => [['column' => 'correction_type', 'op' => 'eq', 'value' => \App\Reports\Datasets\SalaryCorrectionsDataset::RECOVERY]],
            ],
        ],
        'pf_ecr' => [
            'name' => 'PF Statement (ECR)',
            'description' => 'UAN-wise EPF/EPS wages and contributions for last month.',
            'icon' => 'ti ti-shield-check',
            'params' => ['dataset' => 'pf_statement', 'month_from' => '@last_month', 'month_to' => '@last_month'],
        ],
        'esic_statement' => [
            'name' => 'ESIC Statement',
            'description' => 'ESIC wages and contribution for last month.',
            'icon' => 'ti ti-heart-plus',
            'params' => ['dataset' => 'esic_statement', 'month_from' => '@last_month', 'month_to' => '@last_month'],
        ],
        'tds_deducted' => [
            'name' => 'TDS Deducted',
            'description' => 'Income tax deducted from salary this financial year, employee-wise.',
            'icon' => 'ti ti-receipt-tax',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@fy_start_month', 'month_to' => '@last_month',
                'columns' => ['employee_code', 'employee_name', 'earned_gross', 'c_income_tax_tds'],
                'conditions' => [['column' => 'c_income_tax_tds', 'op' => 'gt', 'value' => '0']],
                'group_by' => 'employee_name', 'mode' => 'summary',
            ],
        ],
        'loss_of_pay' => [
            'name' => 'Loss of Pay (LOP)',
            'description' => 'Employees whose salary was cut for absent / unpaid days last month.',
            'icon' => 'ti ti-calendar-x',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month',
                'columns' => ['employee_code', 'employee_name', 'department', 'working_days', 'absent_days', 'lop_days', 'c_leave_attendance_deduction', 'net_pay'],
                'conditions' => [['column' => 'lop_days', 'op' => 'gt', 'value' => '0']],
                'sort_by' => 'lop_days', 'sort_dir' => 'desc',
            ],
        ],
        'draft_salaries' => [
            'name' => 'Salaries Not Yet Transferred',
            'description' => 'Draft salaries of last month still waiting for transfer.',
            'icon' => 'ti ti-hourglass',
            'params' => [
                'dataset' => 'salary_register', 'month_from' => '@last_month', 'month_to' => '@last_month', 'salary_status' => 'draft',
                'columns' => ['employee_code', 'employee_name', 'department', 'earned_gross', 'total_deductions', 'net_pay'],
            ],
        ],
        'attendance_month' => [
            'name' => 'Attendance Summary',
            'description' => 'Present, absent, leave and unmarked days per employee for last month.',
            'icon' => 'ti ti-calendar-stats',
            'params' => ['dataset' => 'attendance_summary', 'month_from' => '@last_month', 'month_to' => '@last_month'],
        ],
        'pending_leaves' => [
            'name' => 'Pending Leave Requests',
            'description' => 'Leaves waiting for approval this financial year.',
            'icon' => 'ti ti-clock-hour-4',
            'params' => ['dataset' => 'leave_requests', 'date_from' => '@fy_start', 'date_to' => '@today', 'leave_status' => 1],
        ],
        'leave_balance' => [
            'name' => 'Leave Balance',
            'description' => 'Entitled, used and remaining paid leave of every employee this year.',
            'icon' => 'ti ti-scale',
            'params' => ['dataset' => 'leave_balance', 'year' => '@this_year'],
        ],
        'salary_not_set' => [
            'name' => 'Salary Not Set',
            'description' => 'Working employees who have no salary in Salary Master today.',
            'icon' => 'ti ti-alert-triangle',
            'params' => ['dataset' => 'salary_structure', 'as_on' => '@today', 'salary_state' => 'missing',
                'columns' => ['employee_code', 'employee_name', 'department', 'designation', 'joining_date']],
        ],
        'salary_structure' => [
            'name' => 'Current Salary Structure',
            'description' => 'Today\'s fixed salary of every working employee with yearly package.',
            'icon' => 'ti ti-cash',
            'params' => ['dataset' => 'salary_structure', 'as_on' => '@today',
                'columns' => ['employee_code', 'employee_name', 'department', 'designation', 'gross_monthly', 'basic_monthly', 'da_monthly', 'other_monthly', 'annual_gross', 'pf_applicable', 'esic_applicable']],
        ],
        'new_joiners' => [
            'name' => 'New Joiners',
            'description' => 'Employees who joined in this financial year.',
            'icon' => 'ti ti-user-plus',
            'params' => ['dataset' => 'employee_master', 'date_from' => '@fy_start', 'date_to' => '@today', 'employee_status' => 'all'],
        ],
        'increments' => [
            'name' => 'Increments This Year',
            'description' => 'Salary increments given this financial year with increase %.',
            'icon' => 'ti ti-trending-up',
            'params' => ['dataset' => 'increment_history', 'date_from' => '@fy_start', 'date_to' => '@today',
                'conditions' => [['column' => 'change_type', 'op' => 'eq', 'value' => 'Increment']]],
        ],
        'bonus_plan' => [
            'name' => 'Bonus & Provisions',
            'description' => '15% bonus plan with Raksha Bandhan / Diwali release and provisions booked.',
            'icon' => 'ti ti-gift',
            'params' => ['dataset' => 'bonus_plan', 'year' => '@this_year'],
        ],
    ],
];
