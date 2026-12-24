<?php

return [
    /*
     * Fonts that can be picked in Settings → Font, for every page (key => label, CSS font list,
     * Google Fonts family to load or null for fonts already on the computer).
     */
    'fonts' => [
        'system' => ['label' => 'System default (no download)', 'stack' => '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Ubuntu, "Helvetica Neue", Arial, sans-serif', 'google' => null],
        'public_sans' => ['label' => 'Public Sans', 'stack' => '"Public Sans", "Segoe UI", Arial, sans-serif', 'google' => 'Public+Sans:wght@400;500;600;700'],
        'inter' => ['label' => 'Inter', 'stack' => 'Inter, "Segoe UI", Arial, sans-serif', 'google' => 'Inter:wght@400;500;600;700'],
        'roboto' => ['label' => 'Roboto', 'stack' => 'Roboto, "Segoe UI", Arial, sans-serif', 'google' => 'Roboto:wght@400;500;700'],
        'open_sans' => ['label' => 'Open Sans', 'stack' => '"Open Sans", "Segoe UI", Arial, sans-serif', 'google' => 'Open+Sans:wght@400;500;600;700'],
        'noto_sans' => ['label' => 'Noto Sans (with Hindi letters)', 'stack' => '"Noto Sans", "Noto Sans Devanagari", "Segoe UI", Arial, sans-serif', 'google' => 'Noto+Sans:wght@400;500;600;700&family=Noto+Sans+Devanagari:wght@400;500;600;700'],
        'poppins' => ['label' => 'Poppins', 'stack' => 'Poppins, "Segoe UI", Arial, sans-serif', 'google' => 'Poppins:wght@400;500;600;700'],
        'lato' => ['label' => 'Lato', 'stack' => 'Lato, "Segoe UI", Arial, sans-serif', 'google' => 'Lato:wght@400;700'],
    ],
    // Text colour of the whole app in light mode (Settings → Text color): body text, headings, muted text.
    // 'default' keeps the theme's own colours.
    'font_colors' => [
        'default' => ['label' => 'Default (theme grey)', 'body' => null, 'heading' => null, 'muted' => null],
        'dark' => ['label' => 'Dark', 'body' => '#3b3747', 'heading' => '#2f2b3d', 'muted' => '#6d6979'],
        'black' => ['label' => 'Black (darkest)', 'body' => '#111111', 'heading' => '#000000', 'muted' => '#444444'],
        'custom' => ['label' => 'Custom colour…', 'body' => null, 'heading' => null, 'muted' => null],
    ],
    // Text size of the whole app (Settings → Text size).
    'font_sizes' => [
        'small' => ['label' => 'Small', 'size' => '0.8125rem'],
        'normal' => ['label' => 'Normal', 'size' => '0.9375rem'],
        'large' => ['label' => 'Large', 'size' => '1rem'],
        'xlarge' => ['label' => 'Extra large', 'size' => '1.0625rem'],
    ],

    'defaults' => [
        'app_name' => 'Baidyanath Payroll',
        // Employee Category picked when a list, sheet or report opens (its name in Employee Categories);
        // the filter can still be cleared to see everyone. Empty or not found = all categories.
        'employee_category' => env('PAYROLL_DEFAULT_EMPLOYEE_CATEGORY', 'Office Staff'),
        'logo_path' => 'brand/baidyanath-logo.png',
        // Icon in the browser tab (both the app and the login page). A full URL or a path under public/.
        'favicon' => env('APP_FAVICON', 'brand/favicon.png'),
        'loader_style' => 'spinner',
        'theme_mode' => 'light',
        'accent_color' => '#d93d2f',
        // Font of the whole app (Settings → Font): a key of 'fonts' below and a key of 'font_sizes'.
        'font_family' => 'public_sans',
        'font_size' => 'large',
        // Text colour (Settings → Text color): a key of 'font_colors', or 'custom' with font_color_custom.
        'font_color' => 'black',
        'font_color_custom' => '#2f2b3d',
        // Hover colours in light mode (Settings): a table row under the mouse, and the rest
        // (side menu, drop-down lists, suggestion lists).
        'hover_table_color' => '#f6f5fb',
        'hover_other_color' => '#f1f0f6',
        // Compensatory Off (CO) leave: hidden everywhere until switched on in Settings.
        'show_compensatory_off' => '0',
    ],

    // Printing payslips (Payroll → Payslips, and the single payslip download).
    'payslip_print' => [
        'per_page' => 3,              // payslips on one page by default (details off)
        'per_page_details' => 2,      // with "Payslip details" ticked the payslips are taller
        'per_page_options' => [2, 3],
        'paper' => 'a4',
        'orientation' => 'portrait',
        // Paper sizes in mm (portrait: width x height).
        'papers' => [
            'a4' => ['label' => 'A4 (210 × 297 mm)', 'width' => 210, 'height' => 297],
            'a3' => ['label' => 'A3 (297 × 420 mm)', 'width' => 297, 'height' => 420],
            'a5' => ['label' => 'A5 (148 × 210 mm)', 'width' => 148, 'height' => 210],
            'letter' => ['label' => 'Letter (216 × 279 mm)', 'width' => 216, 'height' => 279],
            'legal' => ['label' => 'Legal (216 × 356 mm)', 'width' => 216, 'height' => 356],
        ],
        'max' => 500,                 // payslips in one print
    ],

    'access_pending' => [
        'title' => 'Please contact the admin',
        'message' => 'Your account is active, but no role has been assigned yet. Please contact the administrator to get access.',
        'support_label' => 'Contact Admin',
        'support_email' => 'admin@payroll.local',
    ],

    'employee_login' => [
        'default_role' => 'employee',
        'password_help' => 'Minimum 8 characters. Employee will login with their employee email.',
    ],

    'payroll_rules' => [
        // How a day's salary is worked out:
        //  'calendar' – per day = gross / days in the month (30/31). Sundays and holidays
        //               after joining are paid days, e.g. joined 21 Sept => 10 paid days.
        //  'working'  – per day = gross / working days (month minus Sundays and holidays).
        'salary_day_basis' => 'calendar',
        'weekly_off_days' => [0],
        'weekly_off_label' => 'Sunday',
        'attendance_deduction_statuses' => [\App\Support\PayrollConstants::ATTENDANCE_ABSENT],
        'paid_leave_status' => \App\Support\PayrollConstants::LEAVE_APPROVED,
        'attendance_leave_priority' => ['CO', 'EL', 'CL', 'ML'],
        // true = attendance / leave of a month cannot change once that salary is transferred.
        // false = it can; the salary difference is then paid or recovered in a later month (Salary Adjustments).
        'lock_attendance_after_transfer' => false,
        // A month's salary can be generated / transferred only when the months before are transferred.
        'require_previous_month_transfer' => (bool) env('PAYROLL_REQUIRE_PREVIOUS_TRANSFER', true),
        'leave_policy' => [
            'probation_months' => 6,
            'earned_leave_codes' => ['EL'],
            'prorate_paid_leave_codes' => ['EL', 'CL', 'ML'],
            // Unused days of these leaves move into next year (CL / ML start fresh every year).
            'carry_forward_codes' => ['EL'],
            // First year whose unused leave carries forward (e.g. 2026, the year this app started).
            // null = the year of the earliest attendance in the app. Older balances: add them as Extra Leave.
            'carry_forward_start_year' => env('LEAVE_CARRY_FORWARD_START_YEAR'),
            // Most days that may carry into a year; null = no limit (e.g. 30 to cap it).
            'carry_forward_max_days' => null,
        ],
        'pf_rules' => [
            'old' => [
                'effective_from' => null,
                'basic_ceiling' => 15000,
                'employee_rate' => 0.12,
                'employer_pf_rate' => 0.12,
                'employer_pension_rate' => 0,
            ],
            'current' => [
                'effective_from' => '2026-09',
                'basic_ceiling' => 25000,
                'employee_rate' => 0.12,
                'employer_pf_rate' => 0.12,
                'employer_pension_rate' => 0,
            ],
        ],
        // Full & Final settlement. Leave encashment and gratuity are on the last Basic + DA.
        'final_settlement' => [
            'leave_encash_codes' => ['EL'],
            'leave_encash_day_basis' => 26,
            // Payment of Gratuity Act: 15 days' wages (Basic + DA ÷ 26) per year of service after 5 years;
            // a part year above 6 months counts as a full year; capped at ₹20 lakh.
            'gratuity_min_years' => 5,
            'gratuity_days_per_year' => 15,
            'gratuity_day_basis' => 26,
            'gratuity_max' => 2000000,
            // Notice period short: missing days x gross ÷ 30.
            'notice_days' => 30,
            'notice_day_basis' => 30,
        ],        // EPFO ECR file: the employer's 12% is split into EPS (8.33% of wages up to 15,000; none from age 58) and the EPF difference.
        'pf_ecr' => [
            'eps_wage_ceiling' => 15000,
            'eps_rate' => 0.0833,
            'edli_wage_ceiling' => 15000,
            'eps_age_limit' => 58,
        ],
        'esic' => [
            'gross_ceiling' => 21000,
            'employee_rate' => 0.0075,
            'employer_rate' => 0.0325,
        ],
        'gratuity' => [
            'basic_rate' => 0.0481,
        ],
        'bonus' => [
            // Bonus is not in use yet: everything about it (Bonus Provision in salary, the
            // Bonus & Provisions report, the bonus bucket, bonus in the CTC preview) stays hidden.
            // Turn on later with PAYROLL_BONUS_ENABLED=true in .env.
            'enabled' => (bool) env('PAYROLL_BONUS_ENABLED', false),
            'gross_eligibility_ceiling' => 21000,
            'wage_ceiling' => 7000,
            'rate' => 0.0833,
            'annual_basic_rate' => 0.15,
            'monthly_provision_rate' => 0.0125,
            'raksha_bandhan_release_rate' => 0.03,
            'diwali_release_rate' => 0.02,
        ],
        // Income tax (TDS) on salary. Tax on annual (gross x 12 - standard deduction) by the
        // regime's slabs, less the section 87A rebate (with marginal relief), plus 4% cess.
        // New regime figures are for FY 2025-26 (Budget 2025).
        'tax' => [
            'default_regime' => 'new',
            'cess_rate' => 0.04,
            'regimes' => [
                'new' => [
                    'standard_deduction' => 75000,
                    'rebate_income_limit' => 1200000,
                    'rebate_max' => 60000,
                    'marginal_relief' => true,
                    'slabs' => [
                        ['upto' => 400000, 'rate' => 0],
                        ['upto' => 800000, 'rate' => 0.05],
                        ['upto' => 1200000, 'rate' => 0.10],
                        ['upto' => 1600000, 'rate' => 0.15],
                        ['upto' => 2000000, 'rate' => 0.20],
                        ['upto' => 2400000, 'rate' => 0.25],
                        ['upto' => null, 'rate' => 0.30],
                    ],
                ],
                'old' => [
                    'standard_deduction' => 50000,
                    'rebate_income_limit' => 500000,
                    'rebate_max' => 12500,
                    'marginal_relief' => false,
                    'slabs' => [
                        ['upto' => 250000, 'rate' => 0],
                        ['upto' => 500000, 'rate' => 0.05],
                        ['upto' => 1000000, 'rate' => 0.20],
                        ['upto' => null, 'rate' => 0.30],
                    ],
                ],
            ],
        ],
    ],
    // Times are stored in the app timezone (UTC) and shown to people in this one.
    'display_timezone' => env('DISPLAY_TIMEZONE', 'Asia/Kolkata'),

    'pay_treatments' => [
        'earning' => 'Add to Gross / Earnings',
        'employee_deduction' => 'Deduct from Employee Pay',
        'ctc_deduction' => 'Deduct from CTC / Net Pay',
        'company_cost_only' => 'Company Cost Only',
    ],

    // Every search box waits this long after the last key, then searches (no Enter needed).
    'search_delay_ms' => 450,

    'nav_sections' => [
        [
            'title' => '1. Setup',
            'items' => [
                ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'ti ti-smart-home', 'permission' => 'dashboard.view'],
                ['label' => 'Departments', 'route' => 'departments.index', 'icon' => 'ti ti-building-community', 'permission' => 'organization.view'],
                ['label' => 'Designations', 'route' => 'designations.index', 'icon' => 'ti ti-id-badge-2', 'permission' => 'organization.view'],
                ['label' => 'Grades', 'route' => 'grades.index', 'icon' => 'ti ti-stairs', 'permission' => 'organization.view'],
                ['label' => 'Employee Categories', 'route' => 'employee-categories.index', 'icon' => 'ti ti-category', 'permission' => 'organization.view'],
                ['label' => 'Employees', 'route' => 'employees.index', 'icon' => 'ti ti-users', 'permission' => 'employees.view'],
                ['label' => 'Salary Master', 'route' => 'salary-master.index', 'icon' => 'ti ti-cash', 'permission' => 'salary_master.view'],
                ['label' => 'Quick Salary', 'route' => 'salary-master.quick', 'icon' => 'ti ti-bolt', 'permission' => 'quick_salary.view'],
            ],
        ],
        [
            'title' => '2. Attendance',
            'items' => [
                ['label' => 'Holiday Calendar', 'route' => 'holidays.index', 'icon' => 'ti ti-calendar-event', 'permission' => 'attendance.view'],
                ['label' => 'Attendance', 'route' => 'attendance.index', 'icon' => 'ti ti-calendar-check', 'permission' => 'attendance.view'],
                ['label' => 'Quick Attendance', 'route' => 'attendance.quick', 'icon' => 'ti ti-bolt', 'permission' => 'quick_attendance.view'],
                ['label' => 'Leaves', 'route' => 'leaves.applied', 'icon' => 'ti ti-beach', 'permission' => 'leaves.view', 'children' => [
                    ['label' => 'Request for Leave', 'route' => 'leaves.apply', 'permission' => 'leaves.view'],
                    ['label' => 'Applied Leaves', 'route' => 'leaves.applied', 'permission' => 'leaves.view'],
                ]],
            ],
        ],
        [
            'title' => '3. Payroll',
            'items' => [
                // Monthly work first; one-time rule setup after it.
                ['label' => 'Salary Register', 'route' => 'payroll.index', 'icon' => 'ti ti-receipt', 'permission' => 'payroll.view'],
                ['label' => 'Payslips', 'route' => 'payroll.payslips.index', 'icon' => 'ti ti-printer', 'permission' => 'payslips.view'],
                ['label' => 'Loans & Advances', 'route' => 'loans.index', 'icon' => 'ti ti-coins', 'permission' => 'loans.view'],
                ['label' => 'Full & Final', 'route' => 'settlements.index', 'icon' => 'ti ti-door-exit', 'permission' => 'settlements.view'],
                ['label' => 'Payroll Reports', 'route' => 'payroll-reports.index', 'icon' => 'ti ti-file-spreadsheet', 'permission' => 'payroll_reports.view'],
                ['label' => 'Statutory Rules', 'route' => 'payroll-rules.index', 'icon' => 'ti ti-scale', 'permission' => 'payroll_rules.view'],
                ['label' => 'Advanced Formula Rules', 'route' => 'payroll-components.index', 'icon' => 'ti ti-receipt-tax', 'permission' => 'payroll_components.view'],
            ],
        ],
        [
            'title' => '4. Employee Login',
            'items' => [
                ['label' => 'My Attendance', 'route' => 'self-service.index', 'icon' => 'ti ti-calendar-stats', 'permission' => 'self_service.view'],
            ],
        ],
        [
            'title' => '5. Admin',
            'items' => [
                ['label' => 'Roles & Permissions', 'route' => 'rbac.index', 'icon' => 'ti ti-shield-lock', 'permission' => 'rbac.view'],
                ['label' => 'Users', 'route' => 'users.index', 'icon' => 'ti ti-user-cog', 'permission' => 'users.view'],
                ['label' => 'Import Old Data', 'route' => 'imports.index', 'icon' => 'ti ti-file-import', 'permission' => 'imports.manage'],
                ['label' => 'Activity Log', 'route' => 'activity-log.index', 'icon' => 'ti ti-history', 'permission' => 'activity_log.view'],
                ['label' => 'My Profile', 'route' => 'profile.edit', 'icon' => 'ti ti-user-circle', 'permission' => 'profile.update'],
                ['label' => 'Settings', 'route' => 'settings.edit', 'icon' => 'ti ti-settings', 'permission' => 'settings.view'],
                // Everyone can read what the software does.
                ['label' => 'About Software', 'route' => 'about', 'icon' => 'ti ti-info-square-rounded'],
            ],
        ],
    ],

    'tables' => [
        'employees' => [
            'title' => 'Employee DataTable',
            'add_title' => 'Add Employee',
            'modal_id' => 'employeeModal',
            'columns_key' => 'employee_master',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
                // Tick rows → Delete ticked (only with this permission).
                'select' => true,
                'select_permission' => 'employees.delete',
            ],
        ],
        'rbac_users' => [
            'title' => 'Users With Roles',
            'columns_key' => 'rbac_users',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => false,
                'actions' => true,
                'checkbox' => false,
                'column_chooser' => true,
            ],
        ],
        'departments' => [
            'title' => 'Department Master',
            'add_title' => 'Add Department',
            'modal_id' => 'departmentModal',
            'columns_key' => 'departments',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
        'users' => [
            'title' => 'Login Users',
            'add_title' => 'Add User',
            'modal_id' => 'userModal',
            'columns_key' => 'users',
            'features' => ['search' => true, 'length' => true, 'export' => true, 'add' => true, 'actions' => true, 'checkbox' => false, 'column_chooser' => true],
        ],
        'grades' => [
            'title' => 'Grade Master',
            'add_title' => 'Add Grade',
            'edit_title' => 'Edit Grade',
            'modal_id' => 'gradeModal',
            'columns_key' => 'grades',
            'route' => 'grades',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
        'employee_categories' => [
            'title' => 'Employee Category Master',
            'add_title' => 'Add Category',
            'edit_title' => 'Edit Category',
            'modal_id' => 'employeeCategoryModal',
            'columns_key' => 'employee_categories',
            'route' => 'employee-categories',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
        'designations' => [
            'title' => 'Designation Master',
            'add_title' => 'Add Designation',
            'modal_id' => 'designationModal',
            'columns_key' => 'designations',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
        'payroll_runs' => [
            'title' => 'Payroll Runs',
            'add_title' => 'Calculate Payroll',
            'modal_id' => 'payrollRunModal',
            'columns_key' => 'payroll_runs',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => false,
                'column_chooser' => true,
            ],
        ],
        'holidays' => [
            'title' => 'Holiday Calendar',
            'add_title' => 'Add Holiday',
            'modal_id' => 'holidayModal',
            'columns_key' => 'holidays',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
        'attendance' => [
            'title' => 'Attendance Sheet',
            'add_title' => 'Add Attendance',
            'modal_id' => 'attendanceModal',
            'columns_key' => 'attendance',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
        'leave_types' => [
            'title' => 'Leave Types',
            'add_title' => 'Add Leave Type',
            'modal_id' => 'leaveTypeModal',
            'columns_key' => 'leave_types',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
        'leave_requests' => [
            'title' => 'Employee Leave Requests',
            'add_title' => 'Add Leave',
            'modal_id' => 'leaveRequestModal',
            'columns_key' => 'leave_requests',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
        'salary_treatments' => [
            'title' => 'Salary Treatment',
            'add_title' => 'Add Salary Treatment',
            'modal_id' => 'salaryTreatmentModal',
            'columns_key' => 'salary_treatments',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => false,
                'column_chooser' => true,
            ],
        ],
        'payslips' => [
            'title' => 'Payslips',
            'columns_key' => 'payslips',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => false,
                'actions' => true,
                'select' => true,
            ],
        ],
        'salary_heads' => [
            'title' => 'Salary Heads',
            'add_title' => 'Add Head',
            'modal_id' => 'salaryHeadModal',
            'columns_key' => 'salary_heads',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => false,
                'column_chooser' => true,
            ],
        ],
        'payroll_components' => [
            'title' => 'Payroll Formula Rules',
            'add_title' => 'Add Rule',
            'modal_id' => 'payrollComponentModal',
            'columns_key' => 'payroll_components',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
        'statutory_payroll_rules' => [
            'title' => 'Statutory Payroll Rules',
            'add_title' => 'Add Statutory Rule',
            'modal_id' => 'statutoryRuleModal',
            'columns_key' => 'statutory_payroll_rules',
            'features' => [
                'search' => true,
                'length' => true,
                'export' => true,
                'add' => true,
                'actions' => true,
                'checkbox' => true,
                'column_chooser' => true,
            ],
        ],
    ],

    'forms' => [
        // Wide (modal-xl) form: four fields per row on a computer, so less scrolling.
        'employee' => [
            ['type' => 'heading', 'label' => 'Basic details'],
            ['name' => 'serial_no', 'label' => 'Sequence No.', 'type' => 'number', 'class' => 'col-md-3', 'step' => '0.01', 'min' => '0.01', 'help' => 'Order in every list, sheet and report (lowest first; employees without one last). Decimals put someone in between: 2.5 comes after 2 and before 3. The Sr. No. shown there counts 1, 2, 3… in this order.'],
            ['name' => 'employee_code', 'label' => 'Employee Code', 'type' => 'text', 'rule' => 'code', 'required' => true, 'class' => 'col-md-3', 'maxlength' => 40],
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'rule' => 'person_name', 'required' => true, 'class' => 'col-md-3', 'maxlength' => 160],
            ['name' => 'father_name', 'label' => "Father's Name", 'type' => 'text', 'rule' => 'person_name', 'class' => 'col-md-3', 'maxlength' => 160],
            ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'class' => 'col-md-3', 'maxlength' => 160],
            ['name' => 'date_of_birth', 'label' => 'Date of Birth', 'type' => 'date', 'class' => 'col-md-3'],
            ['name' => 'gender', 'label' => 'Gender', 'type' => 'select', 'class' => 'col-md-3', 'options' => \App\Support\PayrollConstants::genderOptions()],
            ['name' => 'mobile', 'label' => 'Mobile', 'type' => 'text', 'rule' => 'mobile', 'class' => 'col-md-3', 'placeholder' => '10 digits', 'maxlength' => 10, 'inputmode' => 'numeric'],
            ['name' => 'designation', 'label' => 'Designation', 'type' => 'select', 'class' => 'col-md-3', 'options_key' => 'designations', 'quick_add' => 'designation'],
            ['name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'class' => 'col-md-3', 'options_key' => 'departments', 'quick_add' => 'department'],
            ['name' => 'joining_date', 'label' => 'Joining Date', 'type' => 'date', 'required' => true, 'class' => 'col-md-3', 'help' => 'Attendance starts from this day.'],
            ['name' => 'grade_id', 'label' => 'Grade', 'type' => 'select', 'class' => 'col-md-3', 'options_key' => 'grades', 'quick_add' => 'grade'],
            ['name' => 'employee_category_id', 'label' => 'Category', 'type' => 'select', 'required' => true, 'class' => 'col-md-3', 'options_key' => 'employee_categories', 'quick_add' => 'employee_category'],
            ['name' => 'reporting_to_id', 'label' => 'Reports To', 'type' => 'select', 'class' => 'col-md-3', 'options_key' => 'reporting_to'],
            ['name' => 'weekly_off_day', 'label' => 'Weekly Off', 'type' => 'select', 'class' => 'col-md-3', 'options_key' => 'weekly_off', 'placeholder' => 'Company default (Sunday)'],
            ['name' => 'is_dealer_employee', 'label' => 'Dealer Employee', 'type' => 'select', 'class' => 'col-md-3', 'default' => 0, 'options' => [0 => 'No', 1 => 'Yes']],
            ['name' => 'aadhaar_number', 'label' => 'Aadhaar Number', 'type' => 'text', 'rule' => 'aadhaar', 'class' => 'col-md-3', 'placeholder' => '12 digits', 'maxlength' => 14, 'inputmode' => 'numeric'],

            ['type' => 'heading', 'label' => 'PF, ESIC & tax'],
            // PF / ESIC numbers are asked only when the employee has PF / ESIC.
            // PF type (the PF rule; options and default are filled in by EmployeeController): no PF,
            // 12% on wages up to 15,000 / 25,000, or on the full Basic + DA. Numbers are asked only with PF / ESIC.
            ['name' => 'pf_rule_id', 'label' => 'PF', 'type' => 'select', 'class' => 'col-md-6', 'options_key' => 'pf_rules', 'placeholder' => 'No PF'],
            ['name' => 'pf_member_id', 'label' => 'PF Member ID', 'type' => 'text', 'rule' => 'pf_member', 'class' => 'col-md-3', 'placeholder' => 'e.g. DLCPM00265020000001234', 'maxlength' => 30, 'help' => 'Its last 4 digits become the Employee Code.', 'show_if' => ['pf_rule_id', '*'], 'show_if_optional' => true],
            ['name' => 'uan_number', 'label' => 'UAN Number', 'type' => 'text', 'rule' => 'uan', 'class' => 'col-md-3', 'placeholder' => '12-digit UAN', 'maxlength' => 12, 'inputmode' => 'numeric', 'show_if' => ['pf_rule_id', '*'], 'show_if_optional' => true],
            ['name' => 'eps_applicable', 'label' => 'Pension (EPS)', 'type' => 'select', 'class' => 'col-md-3', 'default' => 1, 'no_empty' => true, 'options' => [1 => 'Yes', 0 => 'No (not in pension scheme)'], 'help' => 'No: the PF ECR file puts the whole employer share in EPF.', 'show_if' => ['pf_rule_id', '*'], 'show_if_optional' => true],
            ['name' => 'esic_applicable', 'label' => 'ESIC', 'type' => 'select', 'class' => 'col-md-6', 'default' => 1, 'required' => true, 'no_empty' => true, 'options_key' => 'esic_options'],
            ['name' => 'esic_ip_number', 'label' => 'ESIC IP Number', 'type' => 'text', 'rule' => 'esic_ip', 'class' => 'col-md-3', 'placeholder' => '10-digit IP number', 'maxlength' => 10, 'inputmode' => 'numeric', 'show_if' => ['esic_applicable', '1'], 'show_if_optional' => true],
            ['name' => 'work_state', 'label' => 'Work State (PT)', 'type' => 'select', 'class' => 'col-md-3', 'options' => \App\Support\PayrollConstants::indianStates(), 'placeholder' => 'Same as present address', 'help' => 'Professional Tax follows this state.'],
            ['name' => 'pt_applicable', 'label' => 'Professional Tax', 'type' => 'select', 'class' => 'col-md-3', 'default' => 1, 'no_empty' => true, 'options' => [1 => 'Yes', 0 => 'No (exempt)'], 'help' => 'Exempt e.g. for a person with disability.'],
            ['name' => 'pan_number', 'label' => 'PAN', 'type' => 'text', 'rule' => 'pan', 'class' => 'col-md-3', 'placeholder' => 'ABCDE1234F', 'maxlength' => 10],

            // Status: Active or Inactive (separated). An active employee is Permanent, on Probation or serving Notice.
            ['type' => 'heading', 'label' => 'Status'],
            ['name' => 'employment_status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-3', 'default' => 'active', 'required' => true, 'options' => ['active' => 'Active', 'inactive' => 'Inactive (separated)']],
            ['name' => 'employment_stage', 'label' => 'Employment', 'type' => 'select', 'class' => 'col-md-3', 'default' => \App\Support\PayrollConstants::EMPLOYEE_ACTIVE, 'options' => \App\Support\PayrollConstants::employmentStageOptions(), 'show_if' => ['employment_status', 'active']],
            ['name' => 'probation_end_date', 'label' => 'Probation Ends On', 'type' => 'date', 'class' => 'col-md-3', 'help' => 'From the next day the employee is Permanent by itself.', 'show_if' => ['employment_stage', \App\Support\PayrollConstants::EMPLOYEE_PROBATION]],
            ['name' => 'notice_date', 'label' => 'Notice Given On', 'type' => 'date', 'class' => 'col-md-3', 'show_if' => ['employment_stage', \App\Support\PayrollConstants::EMPLOYEE_ON_NOTICE]],
            ['name' => 'separation_date', 'label' => 'Separated On (last working day)', 'type' => 'date', 'class' => 'col-md-3', 'show_if' => ['employment_status', 'inactive']],

            // Address: present on the left | permanent on the right.
            ['type' => 'heading', 'label' => 'Address'],
            ['type' => 'open', 'class' => 'col-lg-6 address-col'],
            ['type' => 'subheading', 'label' => 'Present address'],
            ['name' => 'present_line1', 'label' => 'Address Line 1', 'type' => 'text', 'class' => 'col-12', 'maxlength' => 150, 'placeholder' => 'House no., street'],
            ['name' => 'present_line2', 'label' => 'Address Line 2', 'type' => 'text', 'class' => 'col-12', 'maxlength' => 150, 'placeholder' => 'Area, landmark'],
            ['name' => 'present_city', 'label' => 'City / Town', 'type' => 'text', 'class' => 'col-sm-6', 'maxlength' => 80],
            ['name' => 'present_district', 'label' => 'District', 'type' => 'text', 'class' => 'col-sm-6', 'maxlength' => 80],
            ['name' => 'present_state', 'label' => 'State', 'type' => 'select', 'class' => 'col-sm-6', 'options' => \App\Support\PayrollConstants::indianStates()],
            ['name' => 'present_pincode', 'label' => 'PIN Code', 'type' => 'text', 'rule' => 'pincode', 'class' => 'col-sm-6', 'maxlength' => 6, 'inputmode' => 'numeric'],
            ['type' => 'close'],
            ['type' => 'open', 'class' => 'col-lg-6 address-col address-col-permanent'],
            ['type' => 'subheading', 'label' => 'Permanent address'],
            ['name' => 'permanent_same_as_present', 'label' => 'Same as present address', 'type' => 'checkbox', 'class' => 'col-12', 'default' => 1],
            // Shown only while "Same as present" is not ticked (never required).
            ['name' => 'permanent_line1', 'label' => 'Address Line 1', 'type' => 'text', 'class' => 'col-12', 'maxlength' => 150, 'show_if' => ['permanent_same_as_present', '0'], 'show_if_optional' => true],
            ['name' => 'permanent_line2', 'label' => 'Address Line 2', 'type' => 'text', 'class' => 'col-12', 'maxlength' => 150, 'show_if' => ['permanent_same_as_present', '0'], 'show_if_optional' => true],
            ['name' => 'permanent_city', 'label' => 'City / Town', 'type' => 'text', 'class' => 'col-sm-6', 'maxlength' => 80, 'show_if' => ['permanent_same_as_present', '0'], 'show_if_optional' => true],
            ['name' => 'permanent_district', 'label' => 'District', 'type' => 'text', 'class' => 'col-sm-6', 'maxlength' => 80, 'show_if' => ['permanent_same_as_present', '0'], 'show_if_optional' => true],
            ['name' => 'permanent_state', 'label' => 'State', 'type' => 'select', 'class' => 'col-sm-6', 'options' => \App\Support\PayrollConstants::indianStates(), 'show_if' => ['permanent_same_as_present', '0'], 'show_if_optional' => true],
            ['name' => 'permanent_pincode', 'label' => 'PIN Code', 'type' => 'text', 'rule' => 'pincode', 'class' => 'col-sm-6', 'maxlength' => 6, 'inputmode' => 'numeric', 'show_if' => ['permanent_same_as_present', '0'], 'show_if_optional' => true],
            ['type' => 'close'],

            ['type' => 'heading', 'label' => 'Bank'],
            ['name' => 'bank_name', 'label' => 'Bank Name', 'type' => 'text', 'rule' => 'title', 'class' => 'col-md-3', 'placeholder' => 'e.g. State Bank of India', 'maxlength' => 120],
            ['name' => 'bank_account_number', 'label' => 'Account Number', 'type' => 'text', 'rule' => 'bank_account', 'class' => 'col-md-3', 'maxlength' => 18, 'inputmode' => 'numeric'],
            ['name' => 'bank_ifsc', 'label' => 'IFSC', 'type' => 'text', 'rule' => 'ifsc', 'class' => 'col-md-3', 'placeholder' => 'SBIN0001234', 'maxlength' => 11],
            ['name' => 'payment_mode', 'label' => 'Salary Paid By', 'type' => 'select', 'class' => 'col-md-3', 'default' => \App\Support\PayrollConstants::PAYMENT_BANK, 'options' => \App\Support\PayrollConstants::paymentModeOptions()],
        ],
        'department' => [
            ['name' => 'name', 'label' => 'Department Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'code', 'unique' => 'departments', 'help' => 'Filled from the name; you can change it.', 'label' => 'Department Code', 'type' => 'text', 'rule' => 'code', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-4', 'default' => \App\Support\PayrollConstants::STATUS_ACTIVE, 'options' => \App\Support\PayrollConstants::activeInactiveOptions()],
        ],
        // Login users (Users page). An employee's own login is made from Employees → ⋮ → Create Login.
        'user' => [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'maxlength' => 120, 'class' => 'col-md-6', 'placeholder' => 'e.g. Ravi Sharma or HR Desk'],
            ['name' => 'email', 'label' => 'Email (login)', 'type' => 'email', 'required' => true, 'maxlength' => 160, 'class' => 'col-md-6'],
            // Group first (Internal or an Employee Category), then only that group's roles are offered.
            ['name' => 'role_group', 'label' => 'Group (Employee Category)', 'type' => 'select', 'class' => 'col-md-6', 'options_key' => 'role_groups', 'placeholder' => 'Select a group', 'help' => 'Internal sees every category; a category\'s users see only its employees.'],
            ['name' => 'role_id', 'label' => 'Role', 'type' => 'select', 'class' => 'col-md-6', 'options_key' => 'roles', 'depends_on' => 'role_group', 'placeholder' => 'No role (cannot open any page)'],
            ['name' => 'phone', 'label' => 'Mobile', 'type' => 'text', 'rule' => 'mobile', 'maxlength' => 10, 'inputmode' => 'numeric', 'class' => 'col-md-4', 'placeholder' => '10 digits'],
            ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'maxlength' => 100, 'class' => 'col-md-4', 'help' => 'At least 8 characters. Needed for a new user; when editing, leave empty to keep the current one.'],
            ['name' => 'password_confirmation', 'label' => 'Confirm Password', 'type' => 'password', 'maxlength' => 100, 'class' => 'col-md-4'],
        ],
        'grade' => [
            ['name' => 'name', 'label' => 'Grade Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'class' => 'col-md-4', 'maxlength' => 120, 'placeholder' => 'e.g. Skilled'],
            ['name' => 'code', 'unique' => 'grades', 'help' => 'Filled from the name; you can change it.', 'label' => 'Grade Code', 'type' => 'text', 'rule' => 'code', 'required' => true, 'class' => 'col-md-4', 'maxlength' => 20, 'placeholder' => 'e.g. SK'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-4', 'default' => \App\Support\PayrollConstants::STATUS_ACTIVE, 'options' => \App\Support\PayrollConstants::activeInactiveOptions()],
        ],
        'employee_category' => [
            ['name' => 'name', 'label' => 'Category Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'class' => 'col-md-4', 'maxlength' => 120, 'placeholder' => 'e.g. Operator'],
            ['name' => 'code', 'unique' => 'employee_categories', 'help' => 'Filled from the name; you can change it.', 'label' => 'Category Code', 'type' => 'text', 'rule' => 'code', 'required' => true, 'class' => 'col-md-4', 'maxlength' => 20, 'placeholder' => 'e.g. OP'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-4', 'default' => \App\Support\PayrollConstants::STATUS_ACTIVE, 'options' => \App\Support\PayrollConstants::activeInactiveOptions()],
            // Salary switches of the category (App\Models\EmployeeCategory::SWITCHES); untick to stop it for every employee in it.
            ['name' => 'leave_pay_rule', 'label' => 'Paid leave on the Leave Pay Rule (e.g. Basic + DA ÷ 26 days)', 'type' => 'checkbox', 'default' => 1, 'class' => 'col-md-4', 'help' => 'Unticked: a leave day is paid like any other day (÷ the month\'s days).'],
            ['name' => 'pf_applicable', 'label' => 'PF is cut', 'type' => 'checkbox', 'default' => 1, 'class' => 'col-md-4', 'help' => 'Unticked: no PF for anyone in this category, whatever their own PF type.'],
            ['name' => 'esic_applicable', 'label' => 'ESIC is cut', 'type' => 'checkbox', 'default' => 1, 'class' => 'col-md-4', 'help' => 'Unticked: no ESIC for anyone in this category, whatever their own ESIC choice.'],
        ],
        'designation' => [
            ['name' => 'title', 'label' => 'Designation Title', 'type' => 'text', 'rule' => 'title', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'code', 'unique' => 'designations', 'help' => 'Filled from the name; you can change it.', 'label' => 'Designation Code', 'type' => 'text', 'rule' => 'code', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-4', 'default' => \App\Support\PayrollConstants::STATUS_ACTIVE, 'options' => \App\Support\PayrollConstants::activeInactiveOptions()],
        ],
        'payroll_run' => [
            ['name' => 'period_month', 'label' => 'Payroll Month', 'type' => 'month', 'required' => true, 'class' => 'col-md-12', 'default' => null],
        ],
        'holiday' => [
            ['name' => 'holiday_date', 'label' => 'Holiday Date', 'type' => 'date', 'class' => 'col-md-4', 'help' => 'Not needed for a weekly off.'],
            ['name' => 'name', 'label' => 'Holiday Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'type', 'label' => 'Holiday Type', 'type' => 'select', 'class' => 'col-md-4', 'default' => 'public', 'options' => [
                'public' => 'Public',
                'company' => 'Company',
                'restricted' => 'Restricted',
                'weekly_off' => 'Weekly off (every week)',
            ]],
            // Whose holiday: every Employee Category (none picked), or one or several. A category user's is always their own.
            ['name' => 'categories', 'label' => 'Holiday For', 'type' => 'select', 'multiple' => true, 'class' => 'col-md-4', 'options_key' => 'employee_categories', 'placeholder' => 'All categories', 'help' => 'Leave blank for every category, or pick one or more. Only these employees get the holiday.'],
            ['name' => 'weekday', 'label' => 'Off Every', 'type' => 'select', 'class' => 'col-md-4', 'default' => 0, 'options' => \App\Support\WeeklyOff::DAYS, 'show_if' => ['type', 'weekly_off']],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-4', 'default' => \App\Support\PayrollConstants::STATUS_ACTIVE, 'options' => \App\Support\PayrollConstants::activeInactiveOptions()],
        ],
        'attendance' => [
            ['name' => 'employee_id', 'label' => 'Employee', 'type' => 'select', 'required' => true, 'class' => 'col-md-4', 'options_key' => 'employees'],
            ['name' => 'attendance_date', 'label' => 'Attendance Date', 'type' => 'date', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-4', 'default' => \App\Support\PayrollConstants::ATTENDANCE_PRESENT, 'options' => \App\Support\PayrollConstants::attendanceStatusOptions()],
            ['name' => 'in_time', 'label' => 'In Time', 'type' => 'time', 'class' => 'col-md-3'],
            ['name' => 'out_time', 'label' => 'Out Time', 'type' => 'time', 'class' => 'col-md-3'],
            ['name' => 'work_hours', 'label' => 'Work Hours', 'type' => 'number', 'max' => 24, 'class' => 'col-md-3', 'default' => 0],
            ['name' => 'remarks', 'label' => 'Remarks', 'type' => 'text', 'class' => 'col-md-3'],
        ],
        'leave_type' => [
            ['name' => 'name', 'label' => 'Leave Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'class' => 'col-md-3'],
            ['name' => 'code', 'unique' => 'leave_types', 'help' => 'Filled from the name; you can change it.', 'label' => 'Leave Code', 'type' => 'text', 'rule' => 'leave_code', 'required' => true, 'class' => 'col-md-3'],
            ['name' => 'is_paid', 'label' => 'Paid Leave', 'type' => 'select', 'class' => 'col-md-3', 'default' => 1, 'options' => [
                1 => 'Paid',
                0 => 'Unpaid',
            ]],
            ['name' => 'annual_quota', 'label' => 'Annual Quota', 'type' => 'number', 'max' => 365, 'class' => 'col-md-3', 'default' => 0],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-3', 'default' => \App\Support\PayrollConstants::STATUS_ACTIVE, 'options' => \App\Support\PayrollConstants::activeInactiveOptions()],
        ],
        'leave_request' => [
            ['name' => 'employee_id', 'label' => 'Employee', 'type' => 'select', 'required' => true, 'class' => 'col-md-4', 'options_key' => 'employees'],
            ['name' => 'leave_type_id', 'label' => 'Leave Type', 'type' => 'select', 'required' => true, 'class' => 'col-md-4', 'options_key' => 'leave_types'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-4', 'default' => \App\Support\PayrollConstants::LEAVE_APPROVED, 'options' => \App\Support\PayrollConstants::leaveStatusOptions()],
            ['name' => 'start_date', 'label' => 'Start Date', 'type' => 'date', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'end_date', 'label' => 'End Date', 'type' => 'date', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'reason', 'label' => 'Reason', 'type' => 'text', 'class' => 'col-md-4'],
        ],
        'employee_leave_request' => [
            ['name' => 'leave_type_id', 'label' => 'Leave Type', 'type' => 'select', 'required' => true, 'class' => 'col-md-4', 'options_key' => 'leave_types'],
            ['name' => 'start_date', 'label' => 'Start Date', 'type' => 'date', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'end_date', 'label' => 'End Date', 'type' => 'date', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'reason', 'label' => 'Reason', 'type' => 'text', 'class' => 'col-md-12'],
        ],
        // Salary Master page: head master and the correction of one rate row.
        'salary_head' => [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'maxlength' => 120, 'class' => 'col-md-6', 'placeholder' => 'e.g. Washing Allowance'],
            ['name' => 'sequence', 'label' => 'Sequence', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 999, 'step' => 1, 'default' => 100, 'class' => 'col-md-3', 'help' => 'Order in forms, payslip and reports.'],
            // Options are filled in by the page (SalaryHead::addDeductOptions()).
            ['name' => 'add_deduct', 'label' => 'Add / Deduct', 'type' => 'select', 'required' => true, 'class' => 'col-md-3', 'options_key' => 'add_deduct'],
            ['name' => 'is_active', 'label' => 'Status', 'type' => 'select', 'required' => true, 'class' => 'col-md-3', 'default' => 1, 'options' => [1 => 'Active', 0 => 'Inactive'], 'help' => 'Inactive: not in the Add Salary form and not paid / cut in salaries. Built-in heads stay active.'],
            ['name' => 'categories', 'label' => 'Applies To', 'type' => 'select', 'multiple' => true, 'class' => 'col-md-6', 'options_key' => 'employee_categories', 'placeholder' => 'All categories', 'help' => 'Leave blank for every Employee Category, or pick one or more: only their employees get it.'],
            ['name' => 'is_other', 'label' => 'Show inside "Other" / "Other Expense" in reports, paysheet and payslip', 'type' => 'checkbox', 'class' => 'col-12', 'help' => 'Ticked: an Add head is added to Other, a Deduct head to Other Expense (Salary Master still shows its own name). Not ticked: it has its own column / line.'],
        ],
        'salary_rate' => [
            ['name' => 'rate_type', 'label' => 'Type', 'type' => 'select', 'required' => true, 'class' => 'col-md-6', 'default' => 'amount', 'options' => [
                'amount' => 'Fixed amount (₹ per month)',
                'percent' => '% of Basic',
            ], 'help' => '% of Basic: the amount follows the employee\'s Basic. Basic itself is always a fixed amount.'],
            ['name' => 'value', 'label' => 'Value', 'type' => 'number', 'required' => true, 'min' => 0, 'step' => '0.01', 'class' => 'col-md-6', 'help' => 'Fixed amount: e.g. 8000 = ₹8,000 a month. % of Basic: e.g. 40 = 40% of Basic (₹8,000 when Basic is ₹20,000).'],
            ['name' => 'effective_from', 'label' => 'Effective From', 'type' => 'date', 'required' => true, 'class' => 'col-md-6'],
            ['name' => 'effective_to', 'label' => 'Effective To', 'type' => 'date', 'class' => 'col-md-6', 'help' => 'Leave blank while it applies.'],
        ],
        'salary_treatment' => [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'maxlength' => 120, 'class' => 'col-md-6', 'placeholder' => 'e.g. Advance Recovery'],
            ['name' => 'code', 'unique' => 'salary_treatments', 'help' => 'Filled from the name; you can change it.', 'label' => 'Code', 'type' => 'text', 'rule' => 'slug_code', 'required' => true, 'maxlength' => 40, 'class' => 'col-md-6', 'placeholder' => 'e.g. advance_recovery'],
            // Options are filled in by the page (SalaryTreatment::effectOptions()).
            ['name' => 'effect', 'label' => 'Effect on salary', 'type' => 'select', 'required' => true, 'class' => 'col-12', 'options_key' => 'treatment_effects'],
        ],
        'wage_basis' => [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'maxlength' => 120, 'class' => 'col-md-6', 'placeholder' => 'e.g. Basic + DA + Special Allowance'],
            ['name' => 'code', 'unique' => 'wage_bases', 'help' => 'Filled from the name; you can change it.', 'label' => 'Code', 'type' => 'text', 'rule' => 'slug_code', 'required' => true, 'maxlength' => 40, 'class' => 'col-md-6', 'placeholder' => 'e.g. basic_da_special'],
            // Options are filled in by the page (salary parts and earning heads).
            ['name' => 'parts', 'label' => 'Worked on (tick the salary parts to add up)', 'type' => 'checkboxes', 'required' => true, 'class' => 'col-12', 'options_key' => 'wage_parts', 'help' => 'Gross and Total CTC are whole totals: if one is ticked, the other parts are not added.'],
        ],
        'leave_pay_rule' => [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'maxlength' => 120, 'class' => 'col-md-6', 'placeholder' => 'e.g. Leave on 26 days (Basic + DA)'],
            ['name' => 'day_basis', 'label' => 'Leave day = salary ÷', 'type' => 'number', 'required' => true, 'min' => 20, 'max' => 31, 'step' => 1, 'default' => 26, 'class' => 'col-md-6', 'help' => 'Usually 26. Other paid days stay at ÷ days in the month.'],
            ['name' => 'wage_basis_id', 'label' => 'Paid on (salary parts)', 'type' => 'select', 'required' => true, 'class' => 'col-md-12', 'options_key' => 'wage_bases', 'quick_add' => 'wage_basis', 'help' => 'Only these parts get the leave-day rate (e.g. Basic + DA). Other parts are paid by calendar days.'],
            ['name' => 'effective_from', 'label' => 'Effective From', 'type' => 'date', 'required' => true, 'class' => 'col-md-6', 'help' => 'The open rule before it ends the day before.'],
            ['name' => 'effective_to', 'label' => 'Effective To', 'type' => 'date', 'class' => 'col-md-6', 'help' => 'Leave blank while it applies.'],
        ],
        // Loans & Advances page.
        'employee_loan' => [
            ['name' => 'employee_id', 'label' => 'Employee', 'type' => 'select', 'required' => true, 'class' => 'col-md-6', 'options_key' => 'employees'],
            ['name' => 'loan_type', 'label' => 'Type', 'type' => 'select', 'required' => true, 'no_empty' => true, 'class' => 'col-md-6', 'default' => 'loan', 'options' => \App\Models\EmployeeLoan::TYPES],
            ['name' => 'amount', 'label' => 'Amount Given (₹)', 'type' => 'number', 'required' => true, 'min' => 1, 'step' => '0.01', 'class' => 'col-md-4'],
            ['name' => 'emi_amount', 'label' => 'Monthly EMI (₹)', 'type' => 'number', 'required' => true, 'min' => 1, 'step' => '0.01', 'class' => 'col-md-4', 'help' => 'Cut from every salary until the balance is nil.'],
            ['name' => 'start_month', 'label' => 'Recover From', 'type' => 'month', 'required' => true, 'class' => 'col-md-4', 'help' => 'First salary month the EMI is cut.'],
            ['name' => 'given_on', 'label' => 'Given On', 'type' => 'date', 'class' => 'col-md-4'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'required' => true, 'no_empty' => true, 'class' => 'col-md-4', 'default' => \App\Models\EmployeeLoan::STATUS_ACTIVE, 'options' => [1 => 'Active', 2 => 'Paused (no EMI for now)', 3 => 'Closed']],
            ['name' => 'remarks', 'label' => 'Remarks', 'type' => 'text', 'class' => 'col-md-4', 'maxlength' => 255, 'placeholder' => 'e.g. Medical emergency'],
        ],        // Professional Tax slab (Statutory Rules page): one earned-gross range of one state.
        'professional_tax_slab' => [
            ['name' => 'state', 'label' => 'State', 'type' => 'select', 'required' => true, 'class' => 'col-md-6', 'options' => \App\Support\PayrollConstants::indianStates()],
            ['name' => 'gender', 'label' => 'Only for', 'type' => 'select', 'class' => 'col-md-6', 'options' => [\App\Support\PayrollConstants::GENDER_FEMALE => 'Women', \App\Support\PayrollConstants::GENDER_MALE => 'Men'], 'placeholder' => 'Everyone', 'help' => 'When a state has slabs for women, women use only those.'],
            ['name' => 'min_gross', 'label' => 'Earned Gross From (₹)', 'type' => 'number', 'required' => true, 'min' => 0, 'step' => '0.01', 'default' => 0, 'class' => 'col-md-6'],
            ['name' => 'max_gross', 'label' => 'Earned Gross Up To (₹)', 'type' => 'number', 'min' => 0, 'step' => '0.01', 'class' => 'col-md-6', 'help' => 'Leave blank for "and above".'],
            ['name' => 'monthly_amount', 'label' => 'PT per Month (₹)', 'type' => 'number', 'required' => true, 'min' => 0, 'step' => '0.01', 'default' => 0, 'class' => 'col-md-4'],
            ['name' => 'special_month', 'label' => 'Different Amount In', 'type' => 'select', 'class' => 'col-md-4', 'options' => [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'], 'placeholder' => 'No month', 'help' => 'e.g. Maharashtra: ₹300 in February.'],
            ['name' => 'special_amount', 'label' => 'Amount That Month (₹)', 'type' => 'number', 'min' => 0, 'step' => '0.01', 'class' => 'col-md-4', 'show_if' => ['special_month', '*'], 'show_if_optional' => true],
            ['name' => 'effective_from', 'label' => 'Effective From', 'type' => 'date', 'required' => true, 'class' => 'col-md-6'],
            ['name' => 'effective_to', 'label' => 'Effective To', 'type' => 'date', 'class' => 'col-md-6', 'help' => 'Leave blank while it applies.'],
        ],        'payroll_component' => [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'class' => 'col-md-6'],
            ['name' => 'code', 'unique' => 'payroll_components', 'help' => 'Filled from the name; you can change it.', 'label' => 'Code', 'type' => 'text', 'rule' => 'slug_code', 'required' => true, 'class' => 'col-md-6'],
            ['name' => 'component_type', 'label' => 'Type', 'type' => 'select', 'required' => true, 'class' => 'col-md-4', 'default' => 'deduction', 'options' => [
                'earning' => 'Earning',
                'deduction' => 'Deduction',
                'contribution' => 'Employer Contribution',
                'provision' => 'Provision',
            ]],
            ['name' => 'salary_treatment_id', 'label' => 'Salary Treatment', 'type' => 'select', 'required' => true, 'class' => 'col-md-4', 'options_key' => 'salary_treatments', 'quick_add' => 'salary_treatment'],
            ['name' => 'calculation_type', 'label' => 'Calculation', 'type' => 'select', 'required' => true, 'class' => 'col-md-4', 'default' => 'formula', 'options' => [
                'formula' => 'Formula',
                'fixed' => 'Fixed Amount',
            ]],
            // Only the box the chosen Calculation uses is shown (and required).
            ['name' => 'formula', 'label' => 'Formula', 'type' => 'text', 'class' => 'col-12', 'autocomplete' => 'formula', 'show_if' => ['calculation_type', 'formula'], 'help' => 'Type a field name and pick it from the list (↑ ↓, Enter). Write % directly: gross * 2% (same as gross * 0.02). 0.2 = 20%.'],
            ['name' => 'amount', 'label' => 'Fixed Amount', 'type' => 'number', 'class' => 'col-md-4', 'default' => 0, 'show_if' => ['calculation_type', 'fixed']],
            ['name' => 'sequence', 'label' => 'Order', 'type' => 'number', 'class' => 'col-md-4', 'default' => 100],
            ['name' => 'is_active', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-4', 'default' => 1, 'options' => [
                1 => 'Active',
                0 => 'Inactive',
            ]],
            ['name' => 'categories', 'label' => 'Applies To', 'type' => 'select', 'multiple' => true, 'class' => 'col-md-6', 'options_key' => 'employee_categories', 'placeholder' => 'All categories', 'help' => 'Leave blank for every Employee Category, or pick one or more: only their employees get it.'],
        ],
        'statutory_payroll_rule' => [
            ['name' => 'rule_type', 'label' => 'Rule Type', 'type' => 'select', 'required' => true, 'class' => 'col-md-4', 'default' => 'pf', 'options' => [
                'pf' => 'PF',
                'esic' => 'ESIC',
            ]],
            ['name' => 'name', 'label' => 'Rule Name', 'type' => 'text', 'rule' => 'title', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'class' => 'col-md-4', 'default' => \App\Support\PayrollConstants::STATUS_ACTIVE, 'options' => \App\Support\PayrollConstants::activeInactiveOptions()],
            ['name' => 'effective_from', 'label' => 'Effective From', 'type' => 'date', 'required' => true, 'class' => 'col-md-4'],
            ['name' => 'effective_to', 'label' => 'Effective To', 'type' => 'date', 'class' => 'col-md-4'],
            ['name' => 'wage_basis_id', 'label' => 'Wage Basis', 'type' => 'select', 'required' => true, 'class' => 'col-md-4', 'options_key' => 'wage_bases', 'quick_add' => 'wage_basis'],
            ['name' => 'wage_ceiling', 'label' => 'Wage Ceiling', 'type' => 'number', 'class' => 'col-md-3', 'step' => '0.01'],
            // Rates: "12%" or "0.12" (App\Support\Percent).
            ['name' => 'employee_rate', 'label' => 'Employee Rate', 'type' => 'text', 'inputmode' => 'decimal', 'required' => true, 'class' => 'col-md-3', 'default' => '0%', 'placeholder' => '12% or 0.12', 'help' => 'Type 12% or 0.12 (both are 12%).'],
            ['name' => 'employer_rate', 'label' => 'Employer Rate', 'type' => 'text', 'inputmode' => 'decimal', 'class' => 'col-md-3', 'default' => '0%', 'placeholder' => '12% or 0.12', 'help' => 'Type 12% or 0.12 (both are 12%).'],
            ['name' => 'pension_rate', 'label' => 'Pension Rate', 'type' => 'text', 'inputmode' => 'decimal', 'class' => 'col-md-3', 'default' => '0%', 'placeholder' => '8.33% or 0.0833', 'help' => 'Type 12% or 0.12 (both are 12%).'],
        ],
    ],

    'employee_leave_message' => [
        'title' => 'Leave request note',
        'body' => 'Your request will be submitted as Pending. HR will review the dates, check your available paid leave balance, and approve or reject it before payroll is calculated.',
    ],
];
