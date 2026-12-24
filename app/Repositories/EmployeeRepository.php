<?php

namespace App\Repositories;

use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\Grade;
use App\Models\Role;
use App\Models\StatutoryPayrollRule;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Support\Collection;

class EmployeeRepository
{

    public function departmentsForSelect(): array
    {
        return Department::orderBy('name')->get()->pluck('name', 'id')->toArray();
    }

    public function designationsForSelect(): array
    {
        $masterTitles = Designation::where('status', PayrollConstants::STATUS_ACTIVE)
            ->orderBy('title')
            ->pluck('title')
            ->all();
        $employeeTitles = Employee::whereNotNull('designation')
            ->where('designation', '!=', '')
            ->distinct()
            ->pluck('designation')
            ->all();

        return collect($masterTitles)
            ->merge($employeeTitles)
            ->filter()
            ->unique()
            ->sort()
            ->mapWithKeys(function ($title) {
                return [$title => $title];
            })
            ->toArray();
    }

    public function gradesForSelect(): array
    {
        return Grade::forSelect();
    }

    public function categoriesForSelect(): array
    {
        return EmployeeCategory::forSelect();
    }

    /** Active PF types: wage limits first (lowest first), "full Basic + DA" last. */
    public function pfRulesForSelect(): array
    {
        return StatutoryPayrollRule::activePfRules()->sortBy('wage_ceiling')->sortBy(function ($rule) {
            return (float) $rule->wage_ceiling > 0 ? 0 : 1;
        })->mapWithKeys(function ($rule) {
            return [$rule->id => $rule->pfLabel()];
        })->all();
    }

    /** The PF type a new employee starts with. */
    public function defaultPfRuleId(): ?int
    {
        return optional(StatutoryPayrollRule::defaultPfRule())->id;
    }

    /** "Name (CODE)" of every working employee (Reporting to). */
    public function reportingToOptions(): array
    {
        return Employee::whereIn('status', PayrollConstants::workingEmployeeStatuses())->orderBySerial()->get(['id', 'serial_no', 'name', 'employee_code'])->mapWithKeys(function ($employee) {
            return [$employee->id => $employee->name . ' (' . $employee->employee_code . ')'];
        })->all();
    }

    /** Working employees (not separated) in Sr. No. order, with department and category, for the quick sheets. */
    public function workingInSerialOrder()
    {
        return Employee::with(['department', 'category'])
            ->whereIn('status', \App\Support\PayrollConstants::workingEmployeeStatuses())
            ->orderBySerial()
            ->get();
    }

    /** These employees, in Sr. No. order. */
    public function byIdsInSerialOrder(array $ids)
    {
        return Employee::whereIn('id', $ids)->orderBySerial()->get();
    }

    /** Of these employee ids, the ones that have (not removed) rows in $table, as id => index. */
    public function idsWithRecordsIn(string $table, array $ids): array
    {
        return array_flip(\Illuminate\Support\Facades\DB::table($table)->whereIn('employee_id', $ids)->whereNull('deleted_at')
            ->distinct()->pluck('employee_id')->all());
    }

    public function create(array $data): Employee
    {
        $data['company_id'] = $this->defaultCompany()->id;

        $employee = Employee::create($data);
        // Saved with a probation end date already over: confirmed straight away.
        $this->confirmFinishedProbations($employee->id);

        return $employee->fresh();
    }

    public function update(Employee $employee, array $data): Employee
    {
        $oldJoining = optional($employee->joining_date)->toDateString();
        $newJoining = isset($data['joining_date']) ? \Carbon\Carbon::parse($data['joining_date'])->toDateString() : $oldJoining;

        // Attendance starts on the joining date: moving it later clears the days before it.
        if ($oldJoining && $newJoining > $oldJoining) {
            if (\App\Models\LeaveRequest::where('employee_id', $employee->id)->whereDate('start_date', '<', $newJoining)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'joining_date' => __('messages.attendance.joining_has_leave', ['date' => \Carbon\Carbon::parse($newJoining)->format('d M Y')]),
                ]);
            }
            $before = \App\Models\AttendanceEntry::where('employee_id', $employee->id)->whereDate('attendance_date', '<', $newJoining)->get();
            if ($before->isNotEmpty()) {
                app(\App\Support\AttendanceLock::class)->assertUnlocked($employee->id, $before->min('attendance_date'), $before->max('attendance_date'), 'joining_date');
            }
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($employee, $data, $oldJoining, $newJoining) {
            $employee->update($data);
            if ($oldJoining && $newJoining > $oldJoining) {
                \App\Models\AttendanceEntry::where('employee_id', $employee->id)
                    ->whereDate('attendance_date', '<', $newJoining)
                    ->get()
                    ->each(function ($entry) {
                        $entry->delete(); // one by one, so the activity log records the removed days
                    });
            }
        });
        $this->confirmFinishedProbations($employee->id);

        return $employee->refresh();
    }

    /**
     * Probation is over the day after its end date: the employee becomes Active.
     * The end date is kept, so the profile still shows when they were confirmed.
     */
    public function confirmFinishedProbations(?int $employeeId = null): int
    {
        $logger = app(\App\Support\ActivityLogger::class);
        $employees = Employee::where('status', PayrollConstants::EMPLOYEE_PROBATION)
            ->whereNotNull('probation_end_date')
            ->whereDate('probation_end_date', '<', now()->toDateString())
            ->when($employeeId, function ($query) use ($employeeId) {
                $query->where('id', $employeeId);
            })
            ->get();

        foreach ($employees as $employee) {
            $logger->withoutLogging(function () use ($employee) {
                $employee->update(['status' => PayrollConstants::EMPLOYEE_ACTIVE]);
            });
            $logger->logSystem('employees', 'probation_confirmed', $employee, [
                'status' => [PayrollConstants::employeeStatusLabel(PayrollConstants::EMPLOYEE_PROBATION), PayrollConstants::employeeStatusLabel(PayrollConstants::EMPLOYEE_ACTIVE)],
            ], ['probation_ended' => $employee->probation_end_date->format('d M Y')]);
        }

        return $employees->count();
    }

    public function markSeparated(Employee $employee): Employee
    {
        $employee->update([
            'status' => PayrollConstants::EMPLOYEE_SEPARATED,
            'separation_date' => $employee->separation_date ?: now()->toDateString(),
        ]);

        return $employee;
    }

    public function syncLinkedUserProfile(Employee $employee, array $data): void
    {
        if (! $employee->user) {
            return;
        }

        // A field left out of the save (Quick Employee keeps an old value it could not check) stays as it is.
        $employee->user->update([
            'name' => $data['name'] ?? $employee->name,
            'email' => $data['email'] ?? $employee->email,
        ]);
    }

    public function findUserByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    public function createLoginUser(array $data): User
    {
        return User::create($data);
    }

    public function linkedEmployeeForUser(User $user, Employee $currentEmployee): ?Employee
    {
        return Employee::where('user_id', $user->id)
            ->where('id', '!=', $currentEmployee->id)
            ->first();
    }

    public function roleByCode(string $code): ?Role
    {
        return Role::where('code', $code)->first();
    }

    public function syncUserRole(User $user, Role $role): void
    {
        $user->roles()->sync([$role->id]);
    }

    public function linkLoginUser(Employee $employee, User $user): Employee
    {
        $employee->update(['user_id' => $user->id]);

        return $employee;
    }

    private function defaultCompany(): Company
    {
        return Company::firstOrCreate([
            'code' => 'DEFAULT',
        ], [
            'name' => 'Baidyanath Payroll',
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'status' => PayrollConstants::STATUS_ACTIVE,
        ]);
    }
}
