<?php

namespace App\Reports\Datasets;

use App\Models\Employee;
use App\Reports\ReportDataset;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Employee list with joining, service length, statutory numbers and login access. */
class EmployeeMasterDataset extends ReportDataset
{
    public function key(): string
    {
        return 'employee_master';
    }

    public function label(): string
    {
        return 'Employee Master';
    }

    public function description(): string
    {
        return 'Employee list with department, designation, joining date, service, status, UAN / PF number and login access. Use the joining dates for new joiners.';
    }

    public function icon(): string
    {
        return 'ti ti-users';
    }

    public function category(): string
    {
        return 'Employees';
    }

    public function period(): ?string
    {
        return 'date_range';
    }

    public function periodLabel(): string
    {
        return 'Joining date';
    }

    public function columns(): array
    {
        return $this->employeeColumns(['employee_code', 'employee_name', 'department', 'designation', 'joining_date', 'employee_status']) + [
            'email' => self::col('Email'),
            'father_name' => self::col("Father's Name", 'text', false, 'Personal'),
            'date_of_birth' => self::col('Date of Birth', 'date', false, 'Personal'),
            'aadhaar_number' => self::col('Aadhaar', 'text', false, 'Personal'),
            'address' => self::col('Address', 'text', false, 'Personal'),
            'status_date' => self::col('Status Date', 'date', false, 'Employee'),
            'service_years' => self::col('Service (years)', 'number', true, 'Employee'),
            'login' => self::col('Has Login', 'yesno', false, 'Employee'),
        ];
    }

    public function rows(array $params): Collection
    {
        $ids = $this->employeeIds($params);
        $today = Carbon::today();

        return Employee::with(['department', 'category'])
            ->whereBetween('joining_date', [$params['date_from'], $params['date_to']])
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIn('id', $ids ?: [0]);
            })
            ->get()
            ->map(function (Employee $employee) use ($today) {
                return $this->employeeValues($employee) + [
                    'email' => $employee->email,
            'father_name' => $employee->father_name,
            'date_of_birth' => optional($employee->date_of_birth)->format('Y-m-d'),
            'aadhaar_number' => $employee->aadhaar_number,
            'address' => $employee->address,
            // Probation end / notice / separation date, whichever goes with the status.
            'status_date' => optional($employee->separation_date ?: ($employee->notice_date ?: $employee->probation_end_date))->format('Y-m-d'),
                    'service_years' => $employee->joining_date && $employee->joining_date->lte($today)
                        ? round($employee->joining_date->floatDiffInYears($today), 1)
                        : 0,
                    'login' => (bool) $employee->user_id,
                ];
            });
    }
}
