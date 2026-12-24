<?php

/*
 * Page guides: the (i) button next to each master page title opens these.
 * purpose = what the page is for · steps = what to do · notes = good to know · result = what you get.
 */
return [
    'employees' => [
        'title' => 'Employees – Master Sheet',
        'purpose' => 'The list of everybody on the payroll. Everything else (salary, attendance, leave, payslips, reports) is built on the employee record, so add the employee here first.',
        'steps' => [
            'Click "Add Employee". Fill Basic details: Sr. No. (your own order), Name, Employee Code, Joining Date, Department, Designation.',
            'PF, ESIC & tax: choose the PF type (No PF, 12% up to ₹15,000 / ₹25,000, 12% on full Basic + DA, 12% on Total CTC) and ESIC Yes / No. PF Member ID and UAN are asked only with PF, ESIC IP only with ESIC.',
            'Status: Active or Inactive (separated). An active employee is Permanent, on Probation (give the end date) or on Notice period (give the notice date).',
            'Personal details and Address: present address on the left, permanent on the right ("Same as present" copies it).',
            'Bank: bank, account number, IFSC and how the salary is paid.',
            'Save. Then go to Salary Master and enter the salary.',
        ],
        'notes' => [
            'Sr. No. sets the order of employees in lists, Salary Master, Salary Register and attendance. Employees without one come last.',
            'Weekly Off: leave it as "Company default (Sunday)" unless this employee is off on another day.',
            'Changing PF / ESIC here also changes the running salary; transferred months are never changed.',
            'Probation ends by itself: from the day after the probation end date the employee is Permanent.',
            '⋮ menu on a row: Edit, Mark Separated (opens the form as Inactive), Create Login for self-service.',
            'Email, Aadhaar, PAN, PF Member ID and UAN must be unique.',
        ],
        'result' => 'A complete employee record that payroll, attendance, leave and reports use. The profile (click the name) shows all details, salary history and payslips.',
    ],

    'payslips' => [
        'title' => 'Payslips',
        'purpose' => 'See and print the payslips of many employees at once, draft or transferred, for any months.',
        'steps' => [
            'Give an employee ID range (e.g. 1 to 500) and the months: open Month, click the first month, then the last (the same month twice for one month). Status, Department and search narrow it more.',
            'Tick the payslips to print (ticks stay while you change pages). With none ticked, Print prints every payslip the search and filters show.',
            'Choose payslips on one page (3, or 2 when "Payslip details" is ticked; it changes by itself), the paper (A4, A3, A5, Letter, Legal) and portrait or landscape.',
            'The PDF opens in a new tab: print it from there. Dashed lines show where to cut.',
        ],
        'notes' => [
            'The Status column shows draft or transferred; the printed payslip does not. The employee can download only transferred ones.',
            'The payslips are set in the rows and columns that make them biggest on the paper (e.g. 3 on landscape A4 = 2 x 2), each keeping its normal layout, only smaller.',
            'At most 500 payslips in one print.',
        ],
        'result' => 'One PDF with every payslip, ready to print.',
    ],

    'salary_master' => [
        'title' => 'Salary Master',
        'purpose' => 'The monthly salary of each employee and its history (increments). Payroll uses the salary that is valid in the salary month.',
        'steps' => [
            'Click "Add Salary" and pick the employee. If a salary exists it is filled in; change the amounts for an increment.',
            'Enter Gross, Basic, DA, Other, optional heads (HRA, Special Allowance…), CTC, Loan and Other Expense.',
            'Effective From: the date the new salary starts. The old salary ends the day before by itself.',
            'Income Tax / TDS: Yes to work out tax from slabs, or enter a Fixed TDS per month.',
            'Save.',
        ],
        'notes' => [
            'PF and ESIC are shown here but set on the employee (Employees → PF / ESIC).',
            'Click a row to see the salary history; the pencil corrects an entry. For an increment use Add Salary with a new Effective From date.',
            'Gross must cover Basic + DA + Other + earning heads.',
            'CTC is used by PF on Total CTC; when empty, gross is used.',
        ],
        'result' => 'Correct salary for every month. Salary Register calculates pay from it, and the employee profile shows the history.',
    ],

    'departments' => [
        'title' => 'Departments',
        'purpose' => 'The departments employees belong to (e.g. Office, Field Marketing). Used in the employee form, filters and reports.',
        'steps' => [
            'Click "Add Department". Type the Name; the Code is filled from it (you can change it).',
            'Save. It is now in the Department list of the employee form.',
        ],
        'notes' => [
            'A department can also be added with the "+" next to Department in the employee form.',
            'A code already used shows an error at once.',
            'Marking a department Inactive keeps old records but hides it from new choices.',
        ],
        'result' => 'Employees grouped by department in lists, Salary Register and department-wise reports.',
    ],

    'designations' => [
        'title' => 'Designations',
        'purpose' => 'Job titles (e.g. Sales Representative, Area Sales Manager) shown on the employee record, payslip and reports.',
        'steps' => [
            'Click "Add Designation". Type the Title; the Code is filled from it.',
            'Save. Pick it in the employee form.',
        ],
        'notes' => [
            'Can also be added with the "+" next to Designation in the employee form.',
            'Inactive designations stay on old records but are not offered for new ones.',
        ],
        'result' => 'Clean, consistent job titles everywhere.',
    ],

    'holidays' => [
        'title' => 'Holiday Calendar',
        'purpose' => 'Company holidays and the weekly off. Attendance and salary treat these days as paid days off.',
        'steps' => [
            'Holiday: click "Add Holiday", pick the date, name and type (Public / Company / Restricted), save.',
            'Weekly off for everyone: the "Every Sunday" row (type Weekly off). Edit it to change the day, or make it Inactive.',
            'An employee off on another day: "Set employee weekly off" in the Weekly off card (or Employees → Weekly Off).',
        ],
        'notes' => [
            'A holiday on an employee\'s weekly off stays a weekly off for that employee.',
            'When a weekly off changes, saved "WO" days that became working days are cleared (transferred months stay as they were).',
            'Marking a holiday Inactive turns those days back into working days.',
        ],
        'result' => 'The attendance sheet shows WO / HD by itself, leave does not count these days, and salary pays them.',
    ],

    'leaves' => [
        'title' => 'Leaves',
        'purpose' => 'Leave types (EL, CL, ML…) with their yearly quota, and leave applications for employees.',
        'steps' => [
            'Leave types: add a type with its name (code is filled from it), yearly quota and Paid / Unpaid.',
            'Apply leave: pick the employee, leave type, dates and half / full day, then save.',
            'Approve or reject applied leaves in "Applied Leaves". Approved leave is marked on the attendance sheet by itself.',
        ],
        'notes' => [
            'Weekly offs and holidays inside a leave are not counted as leave days.',
            'Leave above the balance is refused; unpaid leave (LOP) is cut from salary.',
            'Unused EL moves to the next year (carry forward).',
            'Pay: a paid leave day is paid at gross ÷ 26 (Settings); other days at gross ÷ days in the month. Example: gross 30,000, 30-day month, 1 CL → 29 × 1,000 + 1 × 1,153.85 = 30,153.85.',
        ],
        'result' => 'Leave balances per employee, leave marked on attendance, and correct pay for leave days.',
    ],

    'leave_extra' => [
        'title' => 'Extra Leave',
        'purpose' => 'Give an employee extra leave days (or take some back) for a year, e.g. for working on a holiday.',
        'steps' => [
            'Pick the employee, leave type, year and days (use a minus number to take days back). The reason is needed.',
            'Save. The balance below shows quota, carried forward, extra, used and left.',
        ],
        'notes' => [
            'A grant can be removed later; the balance updates at once.',
        ],
        'result' => 'The employee\'s leave balance includes the extra days.',
    ],

    'settlements' => [
        'title' => 'Full & Final',
        'purpose' => 'The final settlement with an employee who leaves: leave encashment, gratuity, notice period shortfall, loan balance and any other item, with the net amount to pay or recover.',
        'steps' => [
            'Mark the employee as Separated (Employees → ⋮ → Mark Separated) with the last working day; employees on notice are listed too.',
            'Generate and transfer the last month\'s salary in the Salary Register as usual.',
            'Open the employee here: leave days, notice days and gratuity are filled in by themselves; change them if needed and add other earnings or deductions.',
            '"Work Out & Save" shows the settlement; "Mark as Settled" locks it and closes the employee\'s open loans.',
            'Download the statement (PDF) to sign and hand over.',
        ],
        'notes' => [
            'Leave encashment = unused EL × (Basic + DA) ÷ 26.',
            'Gratuity = 15/26 × (Basic + DA) × years of service, after 5 years (a part year above 6 months counts as a year), at most ₹20 lakh. Choose "Pay" for death or disablement.',
            'Notice period short = missing days × gross ÷ 30; set the notice period to 0 to waive it.',
            'TDS on these amounts is not worked out here.',
            'Example: Basic + DA ₹26,000, 10 EL, 6 yr 7 mo service → leave 10,000, gratuity 15/26 × 26,000 × 7 = 1,05,000.',
        ],
        'result' => 'A signed-off settlement for every employee who leaves, with nothing left open in loans.',
    ],
    'loans' => [
        'title' => 'Loans & Advances',
        'purpose' => 'Money given to an employee as a loan or a salary advance, taken back from salary as a fixed monthly EMI until nothing is left.',
        'steps' => [
            '"Give Loan / Advance": pick the employee, the amount given, the monthly EMI and the first salary month to recover it from.',
            'Generate salary as usual: each month the EMI (or the smaller balance left) is cut as "Loan Recovery" / "Advance Recovery" and shows on the payslip.',
            'To stop the EMI for a while set the status to Paused; set it back to Active to continue. Closed = no more recovery.',
        ],
        'notes' => [
            'Unreleased salaries of the employee are worked out again as soon as a loan is saved.',
            'A transferred salary keeps what it recovered; the balance is the amount less every recovery.',
            'A loan already recovered in a transferred salary cannot be removed (close it instead), and its amount cannot go below what was recovered.',
            'The old fixed "Loan Amount" in Salary Master still works as before; use one or the other for an employee.',
            'Example: ₹10,000 at ₹3,000 a month from October → Oct 3,000, Nov 3,000, Dec 3,000, Jan 1,000.',
        ],
        'result' => 'Every loan with what is recovered and what is left, and the EMI cut by itself in every salary.',
    ],
    'statutory_rules' => [
        'title' => 'Statutory Rules (PF & ESIC)',
        'purpose' => 'How much PF and ESIC is cut and on what salary: the rates, the wage limit and the wage basis. These are the rules the payroll follows for PF and ESIC.',
        'steps' => [
            'Each PF row is one PF type employees can be given: e.g. 12% on Basic + DA up to ₹25,000.',
            'To add a PF type: "Add Rule", type PF, name, Wage Basis, Wage Ceiling (0 = no limit), Employee and Employer Rate.',
            'Rates can be typed as 12% or 0.12.',
            'Wage Basis = what the rule is worked on (Basic + DA, Gross, Total CTC…). Use "+" next to it to make a new one, e.g. Basic + DA + Special Allowance.',
            'ESIC row: rates and the wage limit (₹21,000), worked on its Wage Basis (now Basic + DA). The amount is on the Basic + DA earned in the month (leave-day pay included) and is rounded up to the next rupee, e.g. 0.75% × 12,022.06 = 90.17 → 91.',
            'ESIC goes by contribution period (1 Apr – 30 Sep, 1 Oct – 31 Mar). Within the limit in the first month of the period (or the first month with a salary in it): ESIC is cut until the period ends, on the actual wage, even if a raise takes it above the limit. Still above the limit when the next period starts: ESIC stops. Setting the employee to No ESIC stops it at once.',
        ],
        'notes' => [
            'Leave Pay Rule (card at the bottom): a paid leave day is paid at the chosen parts (e.g. Basic + DA) ÷ 26; other parts and other days are paid by calendar days. To change it, add a new rule from a date: the old rule ends the day before and older months keep it.',
            'Which PF type an employee has is chosen in Employees, not here.',
            'A rule with dates applies only to salary months inside those dates.',
            'Ceiling changed in the middle of a month: end the old rule the day before (e.g. Effective To 16 Sep) and start the new one (Effective From 17 Sep). PF is then split by days, e.g. 16 days on 15,000 + 14 days on 25,000 = 19,666.67, 12% = 2,360.',
            'A wage basis used by a rule cannot be removed.',
            'Example: Basic 15,000 + DA 2,000, rule "up to 25,000" → PF 12% × 17,000 = ₹2,040.',
        ],
        'result' => 'Correct PF and ESIC for every employee, worked out by itself in the Salary Register and shown on the payslip.',
    ],

    'formula_rules' => [
        'title' => 'Advanced Formula Rules',
        'purpose' => 'The lines of the payslip and how each amount is worked out (earnings, deductions, company costs). Statutory Rules decide PF / ESIC amounts; this page puts them, and every other line, on the payslip.',
        'steps' => [
            'Usually nothing needs to change here.',
            'New line for everyone: "Add Rule". Name (code is filled from it), Type, Salary Treatment.',
            'Calculation Fixed = the same amount each month (e.g. ₹200 canteen). Formula = worked out, e.g. gross * 2% or basic * 0.10. Below the box you see what it means and a sample amount.',
            'Order = position on the payslip (earnings 10–99, deductions 100–199, company costs 200+).',
            'Salary Treatment = what the line does: add to gross, cut from net pay, cut as CTC deduction, or company cost only. "+" makes a new named treatment.',
        ],
        'notes' => [
            'Order does not change any amount, only where the line appears.',
            'A wrong formula (unknown word, missing number) is stopped on save.',
            'Inactive lines are not used and do not appear on payslips.',
            'For one employee only, use Salary Master heads, not a rule here.',
        ],
        'result' => 'Every payslip line with the right amount, every month, for everyone.',
    ],

    'users' => [
        'title' => 'Users',
        'purpose' => 'Everyone who can log in, and the role that decides what each one can see and do. A user need not be an employee (e.g. an accountant or HR desk).',
        'steps' => [
            'Click "Add User": name, email (used to log in), mobile, role and a password of at least 8 characters.',
            'Edit (pencil) to change details or the role; leave the password empty to keep the current one.',
            'Remove (bin) when someone should not log in any more.',
            'Or just pick a role in the row and Save.',
        ],
        'notes' => [
            'An employee\'s own login is made from Employees (⋮ → Create Login); its row here shows the employee. A user cannot be turned into an employee from here.',
            'Removing an employee\'s login keeps the employee; a new login can be made later.',
            'The main admin and your own login are changed from My Profile, not here.',
            'A user without a role cannot open the payroll pages. Each user has exactly one role.',
        ],
        'result' => 'Everyone sees only the menus their role allows.',
    ],

    'roles' => [
        'title' => 'Roles & Permissions',
        'purpose' => 'A role is a set of permissions (view / add / edit pages). Users get a role on the Users page.',
        'steps' => [
            'Add a role: type its name and tick the permissions it needs.',
            'Edit a role to add or remove permissions; it applies to all its users at once.',
        ],
        'notes' => [
            'Give "manage" permissions only to people who should change data.',
            'Super Admin always has every permission.',
        ],
        'result' => 'Safe access: payroll clerks, HR and managers each see only their part.',
    ],

    'dashboard' => [
        'title' => 'Payroll Dashboard',
        'purpose' => 'One look at the payroll: salary month by month, how much is transferred or still in draft, cost by department, today\'s attendance, loss of pay, recent increments and leave waiting for approval.',
        'steps' => [
            'Check "Leave waiting for approval" and approve or reject from Leaves.',
            'Look at "Salary status" for the last month: drafts still have to be transferred from the Salary Register.',
            'Click a card or link to open the page behind it.',
        ],
        'notes' => [
            'Figures come from the Salary Register, so they change as soon as salaries are generated, corrected or transferred.',
            'Only transferred salaries count as paid.',
        ],
        'result' => 'You know what is pending this month and where the money goes.',
    ],
    'attendance' => [
        'title' => 'Attendance – Monthly Sheet',
        'purpose' => 'Day-by-day attendance of every employee for a month: present, absent, leave (with type and half day), weekly off and holiday.',
        'steps' => [
            'Pick the month. Use Search / Department to find employees.',
            'Click a day and choose its status; for Leave pick the leave type (CL, EL, ML…) and full or half day.',
            'Use "All P" to mark a whole column present, then change only the exceptions.',
            'Save.',
        ],
        'notes' => [
            'Sundays (or the employee\'s own weekly off) and holidays from the Holiday Calendar are filled in by themselves.',
            'Days before the joining date cannot be marked.',
            'Salary follows by itself: a draft salary of that month is recalculated at once.',
            'If the month\'s salary is already transferred, the change is still saved; the difference is paid or recovered automatically in the next month (see Salary Register → Salary corrections, "Auto").',
            'Approved leave requests appear here; cancelling the leave clears those days.',
        ],
        'result' => 'Correct paid days for every employee, used by the salary.',
    ],
    'quick_employee' => [
        'title' => 'Quick Employee',
        'purpose' => 'Every working employee in one sheet, one column per main detail (code, name, department, category, PF / ESIC numbers, bank), to add many employees or correct many details at once.',
        'steps' => [
            'Search by name / code or pick an employee category to see only those employees.',
            'Columns: hide the groups you do not need (Personal, PF / ESIC, Bank). Basic details always show.',
            'Change any box: it turns yellow. ↑ ↓ and Enter move to the same column of the row above / below.',
            'To add an employee, press Add row and fill the green row (Code, Name and Joining Date are needed). Press it again for each more employee.',
            'Press Save. Every row is checked like the Employees form; if any row is wrong nothing is saved and that row is named.',
        ],
        'notes' => [
            'A new employee starts Active, with the company PF type, ESIC, PT and pension on, paid by bank (change them in the row).',
            'A PF Member ID gives the Employee Code its last 4 digits, as in the Employees form.',
            'Address, status (probation, notice, separation), reporting manager and login are changed in the Employees form.',
            'Only working employees are listed; separated employees are in Employees.',
        ],
        'result' => 'Many employees added or corrected in one go, checked like the Employees form.',
    ],

    'quick_adjust' => [
        'title' => 'Quick Arrears & Deductions',
        'purpose' => 'Every salary of a month in one sheet, to enter the one-time Arrears / Incentive and Extra Deduction of many employees at once (the same as Adjust on one salary in the Salary Register).',
        'steps' => [
            'Generate the month\'s salary in the Salary Register, then open this sheet from its button.',
            'Search by name / code, or narrow by Emp. Code From / To or employee category.',
            'Type the Arrears / Incentive to add and the Extra Deduction to cut, with a note if you like. A changed box turns yellow and Net Pay shows the new amount.',
            'Press Save. The rows are checked at once (a wrong row is named) and saved in the background; the sheet reloads when it is done.',
        ],
        'notes' => [
            'Only for this month: the amounts are not repeated next month.',
            'An Extra Deduction is in whole rupees. Empty a box (or 0) to take an amount off again.',
            'A transferred salary cannot be changed (it is shown locked); a correction for it goes in a later month.',
            'The arrears and deduction show on the payslip with their notes.',
        ],
        'result' => 'The arrears and deductions of many salaries entered in one go, each on that month\'s salary and payslip.',
    ],

    'quick_salary' => [
        'title' => 'Quick Salary',
        'purpose' => 'Every working employee with today\'s salary in one grid, one column per salary head, to change many salaries at once (increments, a new DA rate, a new allowance for a group).',
        'steps' => [
            'Search by name / code or pick an employee category to see only those employees.',
            'Columns: choose the heads you want to change (or all). Add heads and Deduct heads are listed separately.',
            'Type the new amounts. A changed box turns yellow; arrow keys and Enter move like a spreadsheet.',
            'Give Effective From at the top (for every row) or in a row (for that employee only).',
            'Press Save. Only the changed boxes are saved; a wrong row is named in the message.',
        ],
        'notes' => [
            'Only the boxes you change get a new entry from Effective From; the other heads keep their own dates and history, and the old entry ends the day before.',
            'Empty a box to stop that head from Effective From.',
            'A head shown with % is a % of Basic: type the %, the amount follows.',
            'PF, ESIC, Total Deduct and Net to Account are worked out for a full month as you type, before you save.',
            'Draft salaries from that date are recalculated; transferred months are settled as a difference next month.',
            'One employee\'s full history and the PF / ESIC / TDS choices are in Salary Master.',
        ],
        'result' => 'Many salaries changed in one go, each head with its own history.',
    ],
    'quick_attendance' => [
        'title' => 'Quick Attendance',
        'purpose' => 'Enter only the leave and absent days of the month; every other working day is present by itself. Salary is worked on the month\'s days (30 / 31).',
        'steps' => [
            'Pick the month. Search or filter by department.',
            'For each employee type only the leave days (by type) and absent days. Present and payable days count themselves.',
            'Save. The days are written on the Monthly Sheet by themselves; days not yet marked become present.',
        ],
        'notes' => [
            'Leave cannot be more than the working days of the month. Absent can go up to the whole month: the extra absent days are put on Sundays / holidays (and days still to come), so 28 absent in a 30-day month pays 2 days.',
            'Absent can have a half day (1.5): one date is half absent + half present, half a day of salary is cut, and the sheet shows it as ½A. It needs a working day up to today.',
            'Revert Attendance takes the month back to not marked for the Employee Category picked, until the salary is transferred. It is off when nothing is marked; once all salary of the category is transferred it shows "Salary transferred".',
            'An unchanged row keeps the exact dates already on the sheet.',
            'Leave days are checked against the leave balance. EL stays open: above its balance it is taken from what is left of CL, then ML, and after Save those days show under CL / ML.',
            'Salary follows by itself, like the Monthly Sheet (drafts recalculated, transferred months corrected next month).',
        ],
        'result' => 'A full month of attendance in a few minutes.',
    ],
    'salary_register' => [
        'title' => 'Salary Register',
        'purpose' => 'Generate, check, correct and transfer the salary of a month, and see each payslip.',
        'steps' => [
            'Pick the month. The "Before you generate" checklist shows what is missing (salary not set, attendance not marked, leave pending).',
            'After the month ends click "Generate Salary". Each employee gets a draft salary.',
            'Check the rows: Search by name / employee ID / Sr. No., filter by department or status. Use Edit for extra earning or deduction, Recalculate for one employee after a change.',
            'An employee without a salary yet (joined late, salary added later) can be done alone with Generate on their row.',
            'Transfer one salary, or "Transfer All". A transferred salary is final and its payslip can be downloaded.',
        ],
        'notes' => [
            'Draft salaries follow attendance, leave and Salary Master changes by themselves.',
            'If anything of a transferred month changes later, the system books the difference in the next month that is not transferred ("Salary corrections", marked Auto). What was paid stays as it was, for history.',
            '"Correct" on a transferred row lets you add a correction by hand (e.g. an amount missed for another reason).',
            'Gross shows the salary earned in the month; under it "Monthly salary … paid X of Y days" when days were cut.',
            'Payroll Runs (bottom) keeps every run of every month.',
        ],
        'result' => 'Correct, transferred salaries with payslips, and a full history of every change.',
    ],
    'reports' => [
        'title' => 'Payroll Reports',
        'purpose' => 'Ready-made reports (salary register, payment advice, PF ECR, ESIC, TDS, loss of pay, leave balance, new joiners, increments…) and your own reports with the columns you choose.',
        'steps' => [
            'Click a ready report card, or build one: pick "Which report?", the period and the employees.',
            'Tick the columns, choose "Total by" (e.g. department) and Show.',
            'Press Download and pick Excel, CSV or PDF, or print it, on the page size you pick. Save it to run again later.',
        ],
        'notes' => [
            'Salary figures come from the Salary Register; drafts can be shown or left out with Salary status.',
            'Saved reports can be shared with other users.',
        ],
        'result' => 'Any payroll list you need, ready to print or send.',
    ],
    'sql_query' => [
        'title' => 'SQL Query',
        'purpose' => 'Any list the ready reports do not have: write a query that reads the payroll tables and see the rows at once.',
        'steps' => [
            'Open Reports → SQL Query (only for roles with "Run read-only SQL queries").',
            'Start from an Example, or type a SELECT; click a table or column on the right to put its name in the box.',
            'Press Run (or Ctrl + Enter). Rows come 1,000 at a time: Load next adds the next 1,000 until all are shown.',
            'Download all (CSV) gives every row of the query, however many (sent a row at a time, so it starts at once).',
        ],
        'notes' => [
            'Read only: INSERT, UPDATE, DELETE, CREATE, DROP and the like are refused, and the database itself refuses any write from here.',
            'One query at a time; 15 seconds for each screen of rows, 2 minutes for the CSV. Add ORDER BY so the rows keep the same order from one 1,000 to the next. Logins (users, sessions) and system tables cannot be read.',
            'Removed records stay in the tables with deleted_at filled: add "deleted_at IS NULL" to see only live ones.',
            'Every query run is kept in the Activity Log with who ran it.',
        ],
        'result' => 'The exact list you need, straight from the data.',
    ],
    'activity_log' => [
        'title' => 'Activity Log',
        'purpose' => 'Who changed what and when: every add, change and removal of employees, salary, attendance, leave, payroll, rules and settings, with the old and new values.',
        'steps' => [
            'Pick a tab (module), search by employee or value, filter by who did it, what was done and dates.',
            'Open an entry to see each changed field: before → after.',
        ],
        'notes' => [
            'Automatic changes (draft recalculated, Auto salary correction) are logged under the person whose change caused them.',
            'Entries cannot be edited or removed.',
            'A user of an Employee Category role sees only the entries about their category (its employees, holidays, roles, users and settings, or done by its users) and their own; Internal users see everything.',
        ],
        'result' => 'A complete history to answer "who did this?".',
    ],
    'profile' => [
        'title' => 'My Profile',
        'purpose' => 'Your own name, email, phone, photo and password.',
        'steps' => [
            'Change the details and Save.',
            'To change the password type the new one twice; leave both empty to keep the current one.',
        ],
        'notes' => [
            'The email is what you log in with.',
        ],
        'result' => 'Your account details up to date.',
    ],
    'grades' => [
        'title' => 'Grades',
        'purpose' => 'The grades an employee can have (e.g. SK – Skilled, G2, US – Unskilled). Picked in the employee form.',
        'steps' => [
            'Click "Add Grade". Type the name; the code is filled from it (change it if you want, e.g. SK).',
            'Save. It now shows in the Grade list of the employee form (the "+" there adds one too).',
        ],
        'notes' => [
            'The code must be unique. Old payroll imports match grades by code.',
            'Delete (bin) hides a grade from lists; it stays in the database and employees who have it keep showing it. To only stop offering it, set Status to Inactive.',
        ],
        'result' => 'A grade list to pick from on every employee.',
    ],
    'employee_categories' => [
        'title' => 'Employee Categories',
        'purpose' => 'The categories an employee can belong to (e.g. OP – Operator, FS – Field Staff, MO – Office). Picked in the employee form.',
        'steps' => [
            'Click "Add Category". Type the name; the code is filled from it (change it if you want, e.g. OP).',
            'Save. It now shows in the Category list of the employee form (the "+" there adds one too).',
            'Untick what salary should not do for everyone in the category: paid leave on the Leave Pay Rule (e.g. Basic + DA ÷ 26), PF, ESIC. The "In Salary" column shows them (struck out = off).',
        ],
        'notes' => [
            'All three are ticked for a new category. Unticked PF / ESIC wins over the employee\'s own PF type / ESIC choice; unticked Leave Pay Rule pays a leave day like any other day (÷ the month\'s days).',
            'Draft salaries of the category\'s employees follow at once; transferred salaries stay as they were paid. Moving an employee to another category does the same.',
            'Click a row (not its buttons) to see its employees.',
            'The code must be unique. Old payroll imports match categories by code.',
            'Delete (bin) hides a category from lists; it stays in the database and employees who have it keep showing it. To only stop offering it, set Status to Inactive.',
        ],
        'result' => 'A category list to pick from on every employee.',
    ],
    'imports' => [
        'title' => 'Import Old Data',
        'purpose' => 'Brings employees, designations, departments and monthly salaries from the old payroll system CSV export into this software.',
        'steps' => [
            'Choose the files you want to bring in: EMP_MAST.csv, DESIGNATION.csv, EMPRATE_MAST.csv (DEPARTMENT.csv too, if you have it). One file is enough, e.g. only EMPRATE_MAST.csv when the employees are already in the app.',
            'Click "Check files". This is a trial: everything is read and checked, but nothing is saved.',
            'Read the result: how many will be added / updated, and the list of things to check. Download the row-by-row list if needed.',
            'If it looks right, click "Import now". To fix something first, correct the CSV and upload again.',
        ],
        'notes' => [
            'Safe to run again: everything is matched by its code, so existing records are updated, not duplicated.',
            'EMPRATE_MAST.csv without EMP_MAST.csv: each row goes to the employee with that EMP_CODE already in the app. Rows whose employee is not in the app are skipped and listed under "Things to check".',
            'PF_FLAG / ESIC_FLAG: 1 or Y = yes, 0 or N = no. OFF_DAY sets the employee\'s weekly off.',
            'Values in an unusual format (short PF number, 7-digit ESIC, odd PAN, email or dates) are kept exactly as in the file and listed under "Things to check" so you can correct them later. Only a PF number already on another employee stays blank (it must be unique).',
            'Employees without a row in EMPRATE_MAST get no salary: enter it in Salary Master.',
            'Take a database backup before a big import.',
        ],
        'result' => 'Employees with their department, designation, PF / ESIC, weekly off and salary master ready for payroll.',
    ],
    'settings' => [
        'title' => 'Settings',
        'purpose' => 'The application name, the company name and address printed on reports and payslips, the logo, and the look (theme, colour, loader).',
        'steps' => [
            'Fill the company name and unit / address as they should appear on reports and payslips.',
            'Upload the logo, pick the theme and accent colour, then save.',
        ],
        'notes' => [
            'Changes show on the next page load and on new PDFs.',
            'My look (theme, colours, font, text size, loader) is saved for you only: other users do not see your change. Use company default removes your own look.',
            'An admin can save a look for Everyone: it becomes the company default for users who have not picked their own.',
            'Default Employee Category: the category lists, sheets, employee drop-downs and a new report open on, and the one a new employee starts with. It is the same for all users; the filter on each page can still be changed. Ready-made and saved reports keep their own filters.',
            'Show Compensatory Off: while off, the CO leave type and the Extra Leave page are hidden everywhere (attendance, leave, reports, PDFs, paysheet). Switch it on when comp off is given.',
            'A user of an Employee Category role (with Settings permission) saves these settings for their category only: their category\'s users see them, everyone else keeps the company settings. Reset takes their category back to the company settings.',
        ],
        'result' => 'Payslips and reports with your company name, address and logo.',
    ],

    'labels' => [
        'button' => 'How this page works',
        'purpose' => 'What is this page for?',
        'steps' => 'What to do here',
        'notes' => 'Good to know',
        'result' => 'What you get',
        'close' => 'Got it',
    ],
];
