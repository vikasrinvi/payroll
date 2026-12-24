<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    use \App\Models\Concerns\HasAuditTrail;

    protected $fillable = [
        'company_id',
        'department_id',
        'user_id',
        'employee_code',
        'serial_no',
        'pf_applicable',
        'pf_rule_id',
        'esic_applicable',
        'income_tax_applicable',
        'work_state',
        'eps_applicable',
        'pt_applicable',
        'name',
        'father_name',
        'date_of_birth',
        'aadhaar_number',
        'address',
        'permanent_address',
        'present_line1',
        'present_line2',
        'present_city',
        'present_district',
        'present_state',
        'present_pincode',
        'permanent_line1',
        'permanent_line2',
        'permanent_city',
        'permanent_district',
        'permanent_state',
        'permanent_pincode',
        'permanent_same_as_present',
        'email',
        'mobile',
        'gender',
        'grade_id',
        'employee_category_id',
        'is_dealer_employee',
        'reporting_to_id',
        'weekly_off_day',
        'payment_mode',
        'joining_date',
        'designation',
        'uan_number',
        'pf_member_id',
        'pan_number',
        'esic_ip_number',
        'bank_name',
        'bank_account_number',
        'bank_ifsc',
        'status',
        'probation_end_date',
        'notice_date',
        'separation_date',
    ];

    protected $casts = [
        'status' => 'integer',
        'pf_applicable' => 'boolean',
        'esic_applicable' => 'boolean',
        'income_tax_applicable' => 'boolean',
        'eps_applicable' => 'boolean',
        'pt_applicable' => 'boolean',
        'gender' => 'integer',
        'payment_mode' => 'integer',
        'is_dealer_employee' => 'boolean',
        'permanent_same_as_present' => 'boolean',
        'weekly_off_day' => 'integer',
        'joining_date' => 'date',
        'date_of_birth' => 'date',
        'probation_end_date' => 'date',
        'notice_date' => 'date',
        'separation_date' => 'date',
    ];

    public const ADDRESS_PARTS = ['line1', 'line2', 'city', 'district', 'state', 'pincode'];

    protected static function booted()
    {
        // A category user sees and changes only their own category's employees (see CategoryAccess).
        static::addGlobalScope(new \App\Models\Scopes\EmployeeCategoryScope());
        $guard = function (Employee $employee) {
            $limit = \App\Support\CategoryAccess::limit();
            if ($limit === null) {
                return;
            }
            // A new employee of a category user is always of their category.
            if (! $employee->exists && ! $employee->employee_category_id) {
                $employee->employee_category_id = $limit;
            }
            $own = $employee->user_id && (int) $employee->user_id === (int) \Illuminate\Support\Facades\Auth::id();
            $before = $employee->exists ? $employee->getOriginal('employee_category_id') : null;
            $after = $employee->employee_category_id;
            $sameCategory = (string) $before === (string) $after;
            $allowed = $own && $employee->exists && $sameCategory
                || ((int) $after === $limit && (! $employee->exists || (int) $before === $limit));
            if (! $allowed) {
                \App\Support\CategoryAccess::deny();
            }
        };
        static::saving($guard);
        static::deleting(function (Employee $employee) {
            if (! \App\Support\CategoryAccess::allowsEmployee($employee)) {
                \App\Support\CategoryAccess::deny();
            }
        });

        // "Same as present": permanent parts copy the present ones. The one-line texts
        // (address / permanent_address) are always rebuilt from the parts.
        static::saving(function (Employee $employee) {
            // PF is on exactly when a PF type is chosen.
            if ($employee->isDirty('pf_rule_id') || $employee->pf_rule_id) {
                $employee->pf_applicable = (bool) $employee->pf_rule_id;
            }
            if ($employee->permanent_same_as_present) {
                foreach (self::ADDRESS_PARTS as $part) {
                    $employee->{'permanent_' . $part} = $employee->{'present_' . $part};
                }
            }
            foreach (['present' => 'address', 'permanent' => 'permanent_address'] as $kind => $column) {
                $hasParts = collect(self::ADDRESS_PARTS)->contains(function ($part) use ($employee, $kind) {
                    return trim((string) $employee->{$kind . '_' . $part}) !== '';
                });
                if ($hasParts || $employee->isDirty(collect(self::ADDRESS_PARTS)->map(function ($part) use ($kind) {
                    return $kind . '_' . $part;
                })->all())) {
                    $employee->{$column} = $employee->addressText($kind);
                }
            }
        });
    }

    /** "Line 1, Line 2, City, District, Uttar Pradesh - 284001" */
    public function addressText(string $kind): ?string
    {
        $state = $this->{$kind . '_state'};
        $city = $this->{$kind . '_city'};
        $district = $this->{$kind . '_district'};
        $parts = array_filter([
            $this->{$kind . '_line1'},
            $this->{$kind . '_line2'},
            $city,
            // City and district are often the same (Jhansi, Jhansi): write it once.
            strcasecmp(trim((string) $city), trim((string) $district)) === 0 ? null : $district,
            $state ? (\App\Support\PayrollConstants::indianStates()[$state] ?? $state) : null,
        ], function ($value) {
            return trim((string) $value) !== '';
        });
        $text = implode(', ', array_map('trim', $parts));
        $pin = trim((string) $this->{$kind . '_pincode'});
        if ($pin !== '') {
            $text .= ($text === '' ? '' : ' - ') . $pin;
        }

        return $text === '' ? null : mb_substr($text, 0, 500);
    }

    /**
     * Employees with salary from this date: everyone still working, and anyone who left on or after it
     * (their last month is paid up to the last working day).
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     */
    public function scopeEmployedFrom($query, \Carbon\Carbon $start)
    {
        return $query->where(function ($employed) use ($start) {
            $employed->whereIn('employees.status', \App\Support\PayrollConstants::workingEmployeeStatuses())
                ->orWhere(function ($left) use ($start) {
                    $left->where('employees.status', \App\Support\PayrollConstants::EMPLOYEE_SEPARATED)
                        ->whereDate('employees.separation_date', '>=', $start->toDateString());
                });
        });
    }

    /**
     * Order set by HR (Sr. No.); employees without one come last, by code.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     */
    /** Sequence No. as typed: 3 (not 3.00), 2.5. */
    public function getSerialNoAttribute($value)
    {
        return self::serialValue($value);
    }

    /** A Sequence No. read from the database ("3.00", "2.50") as typed: 3, 2.5. */
    public static function serialValue($value)
    {
        if ($value === null || $value === '') {
            return null;
        }
        $number = (float) $value;

        return floor($number) === $number ? (int) $number : $number;
    }

    /** Sort key of the Sr. No. order for lists sorted in PHP: employees without a Sequence No. last, then by code. */
    public static function serialSortKey(?self $employee): string
    {
        $serial = optional($employee)->serial_no;

        return sprintf('%d-%012.2f-%s', $serial === null ? 1 : 0, (float) $serial, optional($employee)->employee_code);
    }

    /** Whether the Sequence No. column takes decimals yet (migration 2026_10_31_000001). */
    public static function serialAllowsDecimals(): bool
    {
        static $decimal = null;
        if ($decimal === null) {
            $type = \Illuminate\Support\Facades\DB::selectOne("SELECT DATA_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'serial_no'");
            $decimal = $type && strtolower($type->t) === 'decimal';
        }

        return $decimal;
    }

    public function scopeOrderBySerial($query)
    {
        return $query->orderByRaw('employees.serial_no IS NULL')->orderBy('employees.serial_no')->orderBy('employees.employee_code');
    }

    /** PF type: the PF rule (up to 15,000 / 25,000 / full Basic + DA); empty = no PF. */
    public function pfRule()
    {
        return $this->belongsTo(StatutoryPayrollRule::class, 'pf_rule_id');
    }

    /** The employee's values as the employee form (and Quick Employee) shows and sends them back. */
    public function formRecord(): array
    {
        return [
            'employee_code' => $this->employee_code,
            'serial_no' => $this->serial_no,
            'pf_rule_id' => $this->pf_rule_id,
            'esic_applicable' => $this->esic_applicable ? 1 : 0,
            'work_state' => $this->work_state,
            'eps_applicable' => $this->eps_applicable === false ? 0 : 1,
            'pt_applicable' => $this->pt_applicable === false ? 0 : 1,
            'name' => $this->name,
            'email' => $this->email,
            'joining_date' => optional($this->joining_date)->format('Y-m-d'),
            'department_id' => $this->department_id,
            'designation' => $this->designation,
            'uan_number' => $this->uan_number,
            'pf_member_id' => $this->pf_member_id,
            'pan_number' => $this->pan_number,
            'esic_ip_number' => $this->esic_ip_number,
            'bank_name' => $this->bank_name,
            'bank_account_number' => $this->bank_account_number,
            'bank_ifsc' => $this->bank_ifsc,
            'father_name' => $this->father_name,
            'date_of_birth' => optional($this->date_of_birth)->format('Y-m-d'),
            'aadhaar_number' => $this->aadhaar_number,
            'present_line1' => $this->present_line1,
            'present_line2' => $this->present_line2,
            'present_city' => $this->present_city,
            'present_district' => $this->present_district,
            'present_state' => $this->present_state,
            'present_pincode' => $this->present_pincode,
            'permanent_line1' => $this->permanent_line1,
            'permanent_line2' => $this->permanent_line2,
            'permanent_city' => $this->permanent_city,
            'permanent_district' => $this->permanent_district,
            'permanent_state' => $this->permanent_state,
            'permanent_pincode' => $this->permanent_pincode,
            'permanent_same_as_present' => $this->permanent_same_as_present ? 1 : 0,
            'mobile' => $this->mobile,
            'gender' => $this->gender,
            'grade_id' => $this->grade_id,
            'employee_category_id' => $this->employee_category_id,
            'reporting_to_id' => $this->reporting_to_id,
            'is_dealer_employee' => $this->is_dealer_employee ? 1 : 0,
            'payment_mode' => $this->payment_mode,
            'weekly_off_day' => $this->weekly_off_day,
            'probation_end_date' => optional($this->probation_end_date)->format('Y-m-d'),
            'notice_date' => optional($this->notice_date)->format('Y-m-d'),
            'separation_date' => optional($this->separation_date)->format('Y-m-d'),
            'status' => $this->status,
            'employment_status' => $this->status === \App\Support\PayrollConstants::EMPLOYEE_SEPARATED ? 'inactive' : 'active',
            'employment_stage' => $this->status === \App\Support\PayrollConstants::EMPLOYEE_SEPARATED ? \App\Support\PayrollConstants::EMPLOYEE_ACTIVE : $this->status,
        ];
    }

    public function department()
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function grade()
    {
        return $this->belongsTo(Grade::class)->withTrashed();
    }

    public function category()
    {
        return $this->belongsTo(EmployeeCategory::class, 'employee_category_id')->withTrashed();
    }

    /** What the Employee Category filter of lists and sheets matches this employee by: category id, or "none". */
    public function getFilterCategoryKeyAttribute(): string
    {
        return \App\Support\CategoryFilter::key($this);
    }

    /**
     * The role group this employee's login takes its role from: their category id, or "internal" when they
     * have no category (App\Repositories\RbacRepository::employeeGroup).
     */
    public function getLoginGroupAttribute(): string
    {
        $key = $this->filter_category_key;

        return $key === \App\Support\CategoryFilter::NONE ? Role::INTERNAL : $key;
    }

    /** "Internal" or the employee's category name, for the Create Login popup. */
    public function getLoginGroupNameAttribute(): string
    {
        return $this->login_group === Role::INTERNAL ? 'Internal' : (string) optional($this->category)->name;
    }

    /**
     * Does the employee's category allow this in salary (EmployeeCategory::SWITCHES: leave_pay_rule,
     * pf_applicable, esic_applicable)? No category = allowed, as before categories had switches.
     */
    public function categoryAllows(string $switch): bool
    {
        $category = $this->category;

        return ! $category || $category->{$switch} === null || (bool) $category->{$switch};
    }

    public function reportingTo()
    {
        return $this->belongsTo(Employee::class, 'reporting_to_id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function attendanceEntries()
    {
        return $this->hasMany(AttendanceEntry::class);
    }

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /** Salary Master: one row per salary head and period. */
    public function salaryRates()
    {
        return $this->hasMany(EmployeeSalaryRate::class);
    }
}
