<?php

namespace Database\Seeders;

use App\Models\AttendanceEntry;
use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Models\PayrollRun;
use App\Models\Role;
use App\Models\SalaryHead;
use App\Models\User;
use App\Services\PayrollRunService;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * WARNING: this seeder EMPTIES all business tables and refills them with demo
 * data (10 records per master) built around payroll test scenarios.
 * Roles, permissions, settings, payroll components, statutory rules and the
 * admin login are kept.
 *
 * Scenario per employee (payroll month: September 2026, paid month: August 2026):
 *  EMP001 Amit    - full attendance, has loan + other expense, salary revised in April
 *  EMP002 Neha    - 2 days paid casual leave, salary revised from 1 September
 *  EMP003 Ravi    - 1 absent day
 *  EMP004 Priya   - joined mid-month on 21 September
 *  EMP005 Suresh  - low salary: ESIC applies, 2 absent days
 *  EMP006 Pooja   - PF not applicable, half-day leave + 2 days loss of pay
 *  EMP007 Vikram  - high salary: PF wage ceiling + income tax (TDS)
 *  EMP008 Anjali  - on probation, pending leave request
 *  EMP009 Rahul   - on notice, 3 absent days, rejected leave request
 *  EMP010 Karan   - separated, must not appear in payroll
 */
class DemoDataSeeder extends Seeder
{
    private const DEMO_PASSWORD = 'password';

    public function run()
    {
        $this->truncateBusinessData();

        $company = Company::firstOrCreate(['code' => 'DEFAULT'], [
            'name' => 'Baidyanath Payroll',
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'status' => PayrollConstants::STATUS_ACTIVE,
        ]);

        $departments = $this->seedDepartments($company);
        $this->seedDesignations($company);
        $leaveTypes = $this->seedLeaveTypes($company);
        $this->seedHolidays($company);
        $employees = $this->seedEmployees($company, $departments);
        $this->seedSalaryHistories($employees);
        $this->seedLogins($employees);
        $this->seedLeaveRequests($employees, $leaveTypes);
        $this->seedAttendance($employees, $leaveTypes);
        $this->seedPayrollRuns();
    }

    private function truncateBusinessData(): void
    {
        $adminEmail = config('payroll_permissions.admin_user.email');

        Schema::disableForeignKeyConstraints();

        foreach ([
            'payroll_items',
            'payroll_employees',
            'payroll_runs',
            'payroll_periods',
            'attendance_entries',
            'leave_requests',
            'leave_types',
            'holidays',
            'employee_salary_rates',
            'employees',
            'designations',
            'departments',
        ] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->truncate();
            }
        }

        // Remove every login except the admin.
        $userIds = DB::table('users')->where('email', '!=', $adminEmail)->pluck('id');
        DB::table('role_user')->whereIn('user_id', $userIds)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();

        Schema::enableForeignKeyConstraints();
    }

    private function seedDepartments(Company $company)
    {
        return collect([
            ['HR', 'Human Resources', PayrollConstants::STATUS_ACTIVE],
            ['FIN', 'Finance', PayrollConstants::STATUS_ACTIVE],
            ['OPS', 'Operations', PayrollConstants::STATUS_ACTIVE],
            ['IT', 'Information Technology', PayrollConstants::STATUS_ACTIVE],
            ['SAL', 'Sales', PayrollConstants::STATUS_ACTIVE],
            ['MKT', 'Marketing', PayrollConstants::STATUS_ACTIVE],
            ['PRD', 'Production', PayrollConstants::STATUS_ACTIVE],
            ['QA', 'Quality Assurance', PayrollConstants::STATUS_ACTIVE],
            ['ADM', 'Administration', PayrollConstants::STATUS_ACTIVE],
            ['LEG', 'Legal', PayrollConstants::STATUS_INACTIVE],
        ])->mapWithKeys(function (array $row) use ($company) {
            return [$row[0] => Department::create([
                'company_id' => $company->id,
                'code' => $row[0],
                'name' => $row[1],
                'status' => $row[2],
            ])];
        });
    }

    private function seedDesignations(Company $company): void
    {
        foreach ([
            ['HREX', 'HR Executive', 'G2', PayrollConstants::STATUS_ACTIVE],
            ['PAYO', 'Payroll Officer', 'G3', PayrollConstants::STATUS_ACTIVE],
            ['OPSL', 'Operations Lead', 'G4', PayrollConstants::STATUS_ACTIVE],
            ['SUPE', 'Support Executive', 'G1', PayrollConstants::STATUS_ACTIVE],
            ['PRDH', 'Production Helper', 'G1', PayrollConstants::STATUS_ACTIVE],
            ['QAAN', 'QA Analyst', 'G2', PayrollConstants::STATUS_ACTIVE],
            ['ITMG', 'IT Manager', 'G6', PayrollConstants::STATUS_ACTIVE],
            ['MKTE', 'Marketing Executive', 'G2', PayrollConstants::STATUS_ACTIVE],
            ['SALE', 'Sales Executive', 'G2', PayrollConstants::STATUS_ACTIVE],
            ['ADMA', 'Admin Assistant', 'G1', PayrollConstants::STATUS_INACTIVE],
        ] as $row) {
            Designation::create([
                'company_id' => $company->id,
                'code' => $row[0],
                'title' => $row[1],
                'status' => $row[3],
            ]);
        }
    }

    private function seedLeaveTypes(Company $company)
    {
        return collect([
            ['EL', 'Earned Leave', true, 15, PayrollConstants::STATUS_ACTIVE],
            ['CL', 'Casual Leave', true, 10, PayrollConstants::STATUS_ACTIVE],
            ['ML', 'Medical Leave', true, 15, PayrollConstants::STATUS_ACTIVE],
            ['LOP', 'Loss Of Pay', false, 0, PayrollConstants::STATUS_ACTIVE],
            // Comp Off is earned day by day (given as extra leave), never a yearly quota.
            ['CO', 'Compensatory Off', true, 0, PayrollConstants::STATUS_ACTIVE],
            ['MTL', 'Maternity Leave', true, 182, PayrollConstants::STATUS_ACTIVE],
            ['PL', 'Paternity Leave', true, 5, PayrollConstants::STATUS_ACTIVE],
            ['BL', 'Bereavement Leave', true, 3, PayrollConstants::STATUS_ACTIVE],
            ['MRL', 'Marriage Leave', true, 5, PayrollConstants::STATUS_ACTIVE],
            ['STL', 'Study Leave', false, 0, PayrollConstants::STATUS_INACTIVE],
        ])->mapWithKeys(function (array $row) use ($company) {
            return [$row[0] => LeaveType::create([
                'company_id' => $company->id,
                'code' => $row[0],
                'name' => $row[1],
                'is_paid' => $row[2],
                'annual_quota' => $row[3],
                'status' => $row[4],
            ])];
        });
    }

    private function seedHolidays(Company $company): void
    {
        // Rule row: every Sunday is a paid weekly off.
        Holiday::create([
            'company_id' => $company->id,
            'holiday_date' => '1970-01-04',
            'name' => 'Every Sunday',
            'type' => 'weekly_off',
            'status' => PayrollConstants::STATUS_ACTIVE,
        ]);

        // Demo dates only - confirm against the real holiday list before use.
        foreach ([
            ['2026-08-15', 'Independence Day', 'public', PayrollConstants::STATUS_ACTIVE],
            ['2026-09-04', 'Janmashtami', 'public', PayrollConstants::STATUS_ACTIVE],
            ['2026-10-02', 'Gandhi Jayanti', 'public', PayrollConstants::STATUS_ACTIVE],
            ['2026-10-20', 'Dussehra', 'public', PayrollConstants::STATUS_ACTIVE],
            ['2026-11-08', 'Diwali', 'public', PayrollConstants::STATUS_ACTIVE],
            ['2026-11-09', 'Govardhan Puja', 'restricted', PayrollConstants::STATUS_ACTIVE],
            ['2026-11-24', 'Guru Nanak Jayanti', 'public', PayrollConstants::STATUS_ACTIVE],
            ['2026-12-12', 'Company Foundation Day', 'company', PayrollConstants::STATUS_ACTIVE],
            ['2026-12-25', 'Christmas', 'public', PayrollConstants::STATUS_ACTIVE],
            ['2027-01-26', 'Republic Day', 'public', PayrollConstants::STATUS_INACTIVE],
        ] as $row) {
            Holiday::create([
                'company_id' => $company->id,
                'holiday_date' => $row[0],
                'name' => $row[1],
                'type' => $row[2],
                'status' => $row[3],
            ]);
        }
    }

    private function seedEmployees(Company $company, $departments)
    {
        return collect([
            ['EMP001', 'Amit Sharma', 'amit@example.test', 'HR', 'HR Executive', '2025-09-10', PayrollConstants::EMPLOYEE_ACTIVE],
            ['EMP002', 'Neha Verma', 'neha@example.test', 'FIN', 'Payroll Officer', '2026-01-15', PayrollConstants::EMPLOYEE_ACTIVE],
            ['EMP003', 'Ravi Kumar', 'ravi@example.test', 'OPS', 'Operations Lead', '2026-06-01', PayrollConstants::EMPLOYEE_ACTIVE],
            ['EMP004', 'Priya Singh', 'priya@example.test', 'OPS', 'Support Executive', '2026-09-21', PayrollConstants::EMPLOYEE_ACTIVE],
            ['EMP005', 'Suresh Yadav', 'suresh@example.test', 'PRD', 'Production Helper', '2025-11-03', PayrollConstants::EMPLOYEE_ACTIVE],
            ['EMP006', 'Pooja Gupta', 'pooja@example.test', 'QA', 'QA Analyst', '2026-02-02', PayrollConstants::EMPLOYEE_ACTIVE],
            ['EMP007', 'Vikram Mehta', 'vikram@example.test', 'IT', 'IT Manager', '2025-04-01', PayrollConstants::EMPLOYEE_ACTIVE],
            ['EMP008', 'Anjali Nair', 'anjali@example.test', 'MKT', 'Marketing Executive', '2026-08-17', PayrollConstants::EMPLOYEE_PROBATION],
            ['EMP009', 'Rahul Das', 'rahul@example.test', 'SAL', 'Sales Executive', '2025-06-16', PayrollConstants::EMPLOYEE_ON_NOTICE],
            ['EMP010', 'Karan Malhotra', 'karan@example.test', 'ADM', 'Admin Assistant', '2025-01-06', PayrollConstants::EMPLOYEE_SEPARATED],
        ])->mapWithKeys(function (array $row) use ($company, $departments) {
            return [$row[0] => Employee::create([
                'company_id' => $company->id,
                'employee_code' => $row[0],
                'name' => $row[1],
                'email' => $row[2],
                'department_id' => $departments[$row[3]]->id,
                'designation' => $row[4],
                'joining_date' => $row[5],
                'status' => $row[6],
            ])];
        });
    }

    private function seedSalaryHistories($employees): void
    {
        // [from, to, gross, basic, da, other, loan, other expense, pf, esic, income tax]
        $histories = [
            'EMP001' => [
                ['2025-09-10', '2026-03-31', 36000, 18000, 6000, 12000, 1200, 500, true, false, false],
                ['2026-04-01', null, 42000, 21000, 7000, 14000, 1800, 700, true, false, false],
            ],
            'EMP002' => [
                ['2026-01-15', '2026-08-31', 50000, 18000, 8000, 24000, 0, 0, true, false, false],
                ['2026-09-01', null, 58000, 28000, 9000, 21000, 0, 0, true, false, false],
            ],
            'EMP003' => [['2026-06-01', null, 65000, 32500, 10000, 22500, 3200, 0, true, false, false]],
            'EMP004' => [['2026-09-21', null, 36000, 18000, 6000, 12000, 0, 0, true, false, false]],
            'EMP005' => [['2025-11-03', null, 18000, 9000, 3000, 6000, 500, 0, true, true, false]],
            'EMP006' => [['2026-02-02', null, 30000, 15000, 5000, 10000, 0, 300, false, false, false]],
            'EMP007' => [['2025-04-01', null, 150000, 75000, 25000, 50000, 10000, 0, true, false, true]],
            'EMP008' => [['2026-08-17', null, 28000, 14000, 4000, 10000, 0, 0, true, false, false]],
            'EMP009' => [['2025-06-16', null, 45000, 22500, 7500, 15000, 2000, 0, true, false, false]],
            'EMP010' => [['2025-01-06', '2026-07-31', 24000, 12000, 4000, 8000, 0, 0, true, false, false]],
        ];

        // Columns 3-7 are the heads Basic, DA, Other, Loan Amount, Other Expense ($row[2] = their gross, not saved).
        $heads = SalaryHead::pluck('id', 'code');
        $columns = [3 => SalaryHead::BASIC, 4 => SalaryHead::DA, 5 => SalaryHead::OTHER, 6 => SalaryHead::LOAN_AMOUNT, 7 => SalaryHead::OTHER_EXPENSE];
        foreach ($histories as $code => $rows) {
            $employee = $employees[$code];

            foreach ($rows as $row) {
                foreach ($columns as $index => $head) {
                    if ($row[$index] > 0) {
                        EmployeeSalaryRate::create([
                            'employee_id' => $employee->id,
                            'salary_head_id' => $heads[$head],
                            'amount' => $row[$index],
                            'effective_from' => $row[0],
                            'effective_to' => $row[1],
                        ]);
                    }
                }
            }

            // PF / ESIC / slab TDS are the employee's choice (latest salary).
            $latest = end($rows);
            $employee->forceFill([
                'pf_applicable' => $latest[8],
                'esic_applicable' => $latest[9],
                'income_tax_applicable' => $latest[10],
            ])->save();
        }
    }

    private function seedLogins($employees): void
    {
        $roles = Role::all()->keyBy('code');
        $defaultRole = config('payroll.employee_login.default_role');
        $roleByEmployee = [
            'EMP002' => 'payroll_officer',
            'EMP003' => 'hr_admin',
        ];

        foreach ($employees as $code => $employee) {
            if ($employee->status === PayrollConstants::EMPLOYEE_SEPARATED) {
                continue;
            }

            $user = User::create([
                'name' => $employee->name,
                'email' => $employee->email,
                'password' => Hash::make(self::DEMO_PASSWORD),
            ]);

            $role = $roles->get($roleByEmployee[$code] ?? $defaultRole);
            if ($role) {
                $user->roles()->sync([$role->id]);
            }

            $employee->update(['user_id' => $user->id]);
        }
    }

    private function leaveRequestRows(): array
    {
        // [employee, leave type, start, end, days, status, reason]
        return [
            ['EMP003', 'ML', '2026-08-20', '2026-08-20', 1, PayrollConstants::LEAVE_APPROVED, 'Fever'],
            ['EMP002', 'CL', '2026-09-08', '2026-09-09', 2, PayrollConstants::LEAVE_APPROVED, 'Family function'],
            ['EMP006', 'CL', '2026-09-11', '2026-09-11', 0.5, PayrollConstants::LEAVE_APPROVED, 'Bank work (first half)'],
            ['EMP006', 'LOP', '2026-09-24', '2026-09-25', 2, PayrollConstants::LEAVE_APPROVED, 'Personal work'],
            ['EMP009', 'ML', '2026-09-28', '2026-09-28', 1, PayrollConstants::LEAVE_REJECTED, 'Not well'],
            ['EMP004', 'CL', '2026-10-01', '2026-10-01', 1, PayrollConstants::LEAVE_REJECTED, 'Travel'],
            ['EMP005', 'CL', '2026-10-05', '2026-10-05', 1, PayrollConstants::LEAVE_APPROVED, 'Village visit'],
            ['EMP008', 'CL', '2026-10-09', '2026-10-09', 1, PayrollConstants::LEAVE_PENDING, 'Personal work'],
            ['EMP001', 'EL', '2026-10-12', '2026-10-13', 2, PayrollConstants::LEAVE_PENDING, 'Family trip'],
            ['EMP007', 'EL', '2026-10-26', '2026-10-28', 3, PayrollConstants::LEAVE_PENDING, 'Vacation'],
        ];
    }

    private function seedLeaveRequests($employees, $leaveTypes): void
    {
        foreach ($this->leaveRequestRows() as $row) {
            LeaveRequest::create([
                'employee_id' => $employees[$row[0]]->id,
                'leave_type_id' => $leaveTypes[$row[1]]->id,
                'start_date' => $row[2],
                'end_date' => $row[3],
                'days' => $row[4],
                'status' => $row[5],
                'reason' => $row[6],
            ]);
        }
    }

    private function seedAttendance($employees, $leaveTypes): void
    {
        $from = Carbon::create(2026, 8, 1);
        $to = Carbon::create(2026, 10, 7);

        $holidays = Holiday::where('status', PayrollConstants::STATUS_ACTIVE)
            ->where('type', '!=', 'weekly_off')
            ->get()
            ->mapWithKeys(function (Holiday $holiday) {
                return [$holiday->holiday_date->toDateString() => $holiday->name];
            });

        $absent = [
            'EMP003' => ['2026-09-16'],
            'EMP005' => ['2026-09-10', '2026-09-22'],
            'EMP009' => ['2026-09-15', '2026-09-28', '2026-09-29'],
        ];

        // Approved leaves become leave attendance: date => [leave type code, day part]
        $leave = [
            'EMP003' => ['2026-08-20' => ['ML', 'full']],
            'EMP002' => ['2026-09-08' => ['CL', 'full'], '2026-09-09' => ['CL', 'full']],
            'EMP006' => [
                '2026-09-11' => ['CL', 'first_half'],
                '2026-09-24' => ['LOP', 'full'],
                '2026-09-25' => ['LOP', 'full'],
            ],
            'EMP005' => ['2026-10-05' => ['CL', 'full']],
        ];

        $rows = [];
        $now = now();

        foreach ($employees as $code => $employee) {
            if (! in_array($employee->status, PayrollConstants::workingEmployeeStatuses(), true)) {
                continue;
            }

            $start = $employee->joining_date->gt($from) ? $employee->joining_date->copy() : $from->copy();

            for ($date = $start->copy(); $date->lte($to); $date->addDay()) {
                $key = $date->toDateString();
                $leaveTypeId = null;
                $leavePart = null;

                if ($date->isSunday()) {
                    $status = PayrollConstants::ATTENDANCE_WEEKLY_OFF;
                    $remarks = config('payroll.payroll_rules.weekly_off_label', 'Sunday');
                } elseif ($holidays->has($key)) {
                    $status = PayrollConstants::ATTENDANCE_HOLIDAY;
                    $remarks = $holidays->get($key);
                } elseif (isset($leave[$code][$key])) {
                    $status = PayrollConstants::ATTENDANCE_LEAVE;
                    $leaveTypeId = $leaveTypes[$leave[$code][$key][0]]->id;
                    $leavePart = $leave[$code][$key][1];
                    $remarks = $leaveTypes[$leave[$code][$key][0]]->name;
                } elseif (in_array($key, $absent[$code] ?? [], true)) {
                    $status = PayrollConstants::ATTENDANCE_ABSENT;
                    $remarks = 'Absent';
                } else {
                    $status = PayrollConstants::ATTENDANCE_PRESENT;
                    $remarks = 'Present';
                }

                $present = $status === PayrollConstants::ATTENDANCE_PRESENT;

                $rows[] = [
                    'employee_id' => $employee->id,
                    'attendance_date' => $key,
                    'status' => $status,
                    'leave_type_id' => $leaveTypeId,
                    'leave_day_part' => $leavePart,
                    'in_time' => $present ? '09:30:00' : null,
                    'out_time' => $present ? '18:30:00' : null,
                    'work_hours' => $present ? 9 : 0,
                    'remarks' => $remarks,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            AttendanceEntry::insert($chunk);
        }
    }

    private function seedPayrollRuns(): void
    {
        $payroll = app(PayrollRunService::class);

        // August 2026: calculated and paid, so payslips are visible to employees.
        $august = $payroll->calculateDraft('2026-08');
        PayrollEmployee::where('payroll_run_id', $august->id)->update([
            'status' => PayrollConstants::PAYROLL_PAID,
            'settled_at' => now(),
        ]);
        PayrollRun::where('id', $august->id)->update([
            'status' => PayrollConstants::PAYROLL_PAID,
            'locked_at' => now(),
        ]);

        // September 2026: calculated, waiting for payment release.
        $payroll->calculateDraft('2026-09');
    }
}
