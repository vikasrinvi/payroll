<?php

namespace App\Support;

/**
 * Every status stored in the database is a number. The meaning of each number
 * lives here, and the same maps are used for column comments, form options,
 * validation and labels.
 */
class PayrollConstants
{
    // Master records: companies, departments, designations, roles, holidays,
    // leave types, salary histories and statutory rules.
    public const STATUS_INACTIVE = 0;
    public const STATUS_ACTIVE = 1;

    // employees.status
    public const EMPLOYEE_ACTIVE = 1;
    public const EMPLOYEE_PROBATION = 2;
    public const EMPLOYEE_ON_NOTICE = 3;
    public const EMPLOYEE_SEPARATED = 4;

    public const GENDER_MALE = 1;
    public const GENDER_FEMALE = 2;
    public const GENDER_OTHER = 3;

    public const PAYMENT_BANK = 1;
    public const PAYMENT_CASH = 2;
    public const PAYMENT_CHEQUE = 3;

    // leave_requests.status
    public const LEAVE_PENDING = 1;
    public const LEAVE_APPROVED = 2;
    public const LEAVE_REJECTED = 3;

    // payroll_runs.status and payroll_employees.status
    public const PAYROLL_DRAFT = 1;
    public const PAYROLL_CALCULATED = 2;
    public const PAYROLL_PAID = 3;

    // payroll_periods.status
    public const PAYROLL_PERIOD_OPEN = 1;
    public const PAYROLL_PERIOD_CLOSED = 2;

    // attendance_entries.status
    public const ATTENDANCE_PRESENT = 1;
    public const ATTENDANCE_ABSENT = 2;
    public const ATTENDANCE_LEAVE = 3;
    public const ATTENDANCE_WEEKLY_OFF = 4;
    public const ATTENDANCE_HOLIDAY = 5;

    // Screen-only attendance keys. These are never stored in the database.
    public const ATTENDANCE_KEY_NOT_JOINED = 'not_joined';
    public const ATTENDANCE_KEY_NOT_MARKED = 'not_marked';
    public const ATTENDANCE_KEY_FUTURE = 'future';

    // payroll_components.component_type / calculation_type
    public const COMPONENT_EARNING = 'earning';
    public const COMPONENT_DEDUCTION = 'deduction';
    public const CALCULATION_FORMULA = 'formula';

    // What a payroll line does to the salary (salary_treatments.code, payroll_items.meta.pay_treatment).
    public const TREATMENT_EARNING = 'earning';
    public const TREATMENT_EMPLOYEE_DEDUCTION = 'employee_deduction';
    public const TREATMENT_CTC_DEDUCTION = 'ctc_deduction';
    public const TREATMENT_COMPANY_COST = 'company_cost_only';

    // Formulas of the statutory lines (payroll_items.meta.formula).
    public const FORMULA_EMPLOYEE_PF = 'employee_pf_amount';
    public const FORMULA_EMPLOYEE_ESIC = 'employee_esic_amount';
    public const FORMULA_MONTHLY_TAX = 'monthly_tax';

    public static function workingEmployeeStatuses(): array
    {
        return [
            self::EMPLOYEE_ACTIVE,
            self::EMPLOYEE_PROBATION,
            self::EMPLOYEE_ON_NOTICE,
        ];
    }

    public static function activeInactiveOptions(): array
    {
        return [
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_INACTIVE => 'Inactive',
        ];
    }

    public static function genderOptions(): array
    {
        return [
            self::GENDER_MALE => 'Male',
            self::GENDER_FEMALE => 'Female',
            self::GENDER_OTHER => 'Other',
        ];
    }

    public static function paymentModeOptions(): array
    {
        return [
            self::PAYMENT_BANK => 'Bank transfer',
            self::PAYMENT_CASH => 'Cash',
            self::PAYMENT_CHEQUE => 'Cheque',
        ];
    }

    /** Indian states and union territories: code => name (code is stored, e.g. UP). */
    public static function indianStates(): array
    {
        return [
            'AN' => 'Andaman and Nicobar Islands', 'AP' => 'Andhra Pradesh', 'AR' => 'Arunachal Pradesh', 'AS' => 'Assam',
            'BR' => 'Bihar', 'CH' => 'Chandigarh', 'CG' => 'Chhattisgarh', 'DH' => 'Dadra and Nagar Haveli and Daman and Diu',
            'DL' => 'Delhi', 'GA' => 'Goa', 'GJ' => 'Gujarat', 'HR' => 'Haryana', 'HP' => 'Himachal Pradesh',
            'JK' => 'Jammu and Kashmir', 'JH' => 'Jharkhand', 'KA' => 'Karnataka', 'KL' => 'Kerala', 'LA' => 'Ladakh',
            'LD' => 'Lakshadweep', 'MP' => 'Madhya Pradesh', 'MH' => 'Maharashtra', 'MN' => 'Manipur', 'ML' => 'Meghalaya',
            'MZ' => 'Mizoram', 'NL' => 'Nagaland', 'OD' => 'Odisha', 'PY' => 'Puducherry', 'PB' => 'Punjab',
            'RJ' => 'Rajasthan', 'SK' => 'Sikkim', 'TN' => 'Tamil Nadu', 'TS' => 'Telangana', 'TR' => 'Tripura',
            'UP' => 'Uttar Pradesh', 'UK' => 'Uttarakhand', 'WB' => 'West Bengal',
        ];
    }

    /**
     * @param  int|string|null  $value
     */
    public static function genderLabel($value): string
    {
        return self::label(self::genderOptions(), $value);
    }

    /**
     * @param  int|string|null  $value
     */
    public static function paymentModeLabel($value): string
    {
        return self::label(self::paymentModeOptions(), $value);
    }

    /**
     * An employee is Active or Inactive (separated). An active one is Permanent, on Probation or serving
     * Notice: these are the stored status codes 1-3; Inactive is 4.
     */
    public static function employmentStageOptions(): array
    {
        return [
            self::EMPLOYEE_ACTIVE => 'Permanent',
            self::EMPLOYEE_PROBATION => 'Probation',
            self::EMPLOYEE_ON_NOTICE => 'Notice period',
        ];
    }

    public static function employeeStatusOptions(): array
    {
        return [
            self::EMPLOYEE_ACTIVE => 'Active · Permanent',
            self::EMPLOYEE_PROBATION => 'Active · Probation',
            self::EMPLOYEE_ON_NOTICE => 'Active · Notice period',
            self::EMPLOYEE_SEPARATED => 'Inactive',
        ];
    }

    public static function leaveStatusOptions(): array
    {
        return [
            self::LEAVE_PENDING => 'Pending',
            self::LEAVE_APPROVED => 'Approved',
            self::LEAVE_REJECTED => 'Rejected',
        ];
    }

    public static function payrollStatusOptions(): array
    {
        return [
            self::PAYROLL_DRAFT => 'Draft',
            self::PAYROLL_CALCULATED => 'Calculated',
            self::PAYROLL_PAID => 'Paid',
        ];
    }

    public static function payrollPeriodStatusOptions(): array
    {
        return [
            self::PAYROLL_PERIOD_OPEN => 'Open',
            self::PAYROLL_PERIOD_CLOSED => 'Closed',
        ];
    }

    public static function attendanceStatusOptions(): array
    {
        return [
            self::ATTENDANCE_PRESENT => 'Present',
            self::ATTENDANCE_ABSENT => 'Absent',
            self::ATTENDANCE_LEAVE => 'Leave',
            self::ATTENDANCE_WEEKLY_OFF => 'Weekly Off',
            self::ATTENDANCE_HOLIDAY => 'Holiday',
        ];
    }

    /**
     * Keys used by the attendance screens and their JavaScript (CSS classes,
     * toggle values). They are converted to the stored number before saving.
     */
    public static function attendanceKeys(): array
    {
        return [
            self::ATTENDANCE_PRESENT => 'present',
            self::ATTENDANCE_ABSENT => 'absent',
            self::ATTENDANCE_LEAVE => 'leave',
            self::ATTENDANCE_WEEKLY_OFF => 'weekly_off',
            self::ATTENDANCE_HOLIDAY => 'holiday',
        ];
    }

    /**
     * @param  int|string|null  $status
     */
    public static function attendanceKey($status): ?string
    {
        if ($status === null || $status === '') {
            return null;
        }

        return self::attendanceKeys()[(int) $status] ?? null;
    }

    /**
     * Accepts either a stored number or a screen key and returns the stored number.
     *
     * @param  int|string|null  $value
     */
    public static function attendanceCode($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return array_key_exists((int) $value, self::attendanceKeys()) ? (int) $value : null;
        }

        $code = array_search((string) $value, self::attendanceKeys(), true);

        return $code === false ? null : (int) $code;
    }

    /**
     * @param  int|string|null  $value
     */
    public static function label(array $options, $value, string $fallback = '-'): string
    {
        if ($value === null || $value === '') {
            return $fallback;
        }

        return $options[(int) $value] ?? $fallback;
    }

    /**
     * @param  int|string|null  $value
     */
    public static function statusLabel($value): string
    {
        return self::label(self::activeInactiveOptions(), $value);
    }

    /**
     * @param  int|string|null  $value
     */
    public static function employeeStatusLabel($value): string
    {
        return self::label(self::employeeStatusOptions(), $value);
    }

    /**
     * @param  int|string|null  $value
     */
    public static function leaveStatusLabel($value): string
    {
        return self::label(self::leaveStatusOptions(), $value);
    }

    /**
     * @param  int|string|null  $value
     */
    public static function payrollStatusLabel($value): string
    {
        return self::label(self::payrollStatusOptions(), $value);
    }

    /**
     * @param  int|string|null  $value
     */
    public static function attendanceStatusLabel($value): string
    {
        return self::label(self::attendanceStatusOptions(), $value);
    }

    /**
     * Validation rule that only allows the numbers defined in an options map.
     */
    public static function inRule(array $options): string
    {
        return 'in:' . implode(',', array_keys($options));
    }

    /**
     * Column comment text, e.g. "1 = Active, 0 = Inactive".
     */
    public static function columnComment(array $options): string
    {
        $parts = [];
        foreach ($options as $value => $label) {
            $parts[] = $value . ' = ' . $label;
        }

        return implode(', ', $parts);
    }

    public static function yesNoOptions(): array
    {
        return [
            1 => 'Yes',
            0 => 'No',
        ];
    }
}
