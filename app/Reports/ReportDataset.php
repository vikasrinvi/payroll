<?php

namespace App\Reports;

use App\Models\Employee;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * One kind of report data (salary register, PF statement, attendance…).
 *
 * A dataset only says which columns exist, which filters make sense, and how
 * to fetch rows for the chosen period/employees. Searching, conditions,
 * grouping, totals, sorting, paging and export are done by ReportEngine, the
 * same way for every dataset.
 */
abstract class ReportDataset
{
    /** Column types the engine knows how to format, compare and total. */
    public const NUMERIC_TYPES = ['money', 'number', 'days'];

    /** Columns that describe the employee, shown once when the same employee has several rows. */
    public const EMPLOYEE_COLUMNS = ['serial_no', 'employee_code', 'employee_name', 'department', 'employee_category', 'designation', 'uan_number', 'pf_member_id', 'pan_number', 'esic_ip_number', 'payment_mode', 'bank_group', 'bank_name', 'bank_account_number', 'bank_ifsc', 'joining_date', 'employee_status'];

    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function description(): string;

    /** 'month_range' | 'year' | 'date_range' | 'as_on' | null */
    abstract public function period(): ?string;

    /** key => ['label', 'type', 'default', 'section'] */
    abstract public function columns(): array;

    /** Rows as plain arrays keyed by column key (raw values, not formatted). */
    abstract public function rows(array $params): Collection;

    /**
     * Named sets of columns a ready-made report can ask for (e.g. "@other_heads"), worked out when the report runs,
     * so a report can list columns that come from a master: token => column keys.
     */
    public function columnSets(): array
    {
        return [];
    }

    public function icon(): string
    {
        return 'ti ti-report';
    }

    public function category(): string
    {
        return 'Salary';
    }

    public function periodLabel(): string
    {
        return [
            'month_range' => 'Salary month',
            'year' => 'Year',
            'date_range' => 'Dates',
            'as_on' => 'As on date',
        ][$this->period()] ?? 'Period';
    }

    /** Which employee filters apply (department, employee, employee_status, pf, esic, tds, salary_status, leave_status, leave_type, salary_state). */
    public function filters(): array
    {
        return ['department', 'employee', 'employee_status'];
    }

    /** filters() with Employee Category next to Department (every dataset that filters by department). */
    public function filterKeys(): array
    {
        $filters = $this->filters();
        $at = array_search('department', $filters, true);

        return $at === false || in_array('category', $filters, true) ? $filters : array_merge(array_slice($filters, 0, $at + 1), ['category'], array_slice($filters, $at + 1));
    }

    public function defaultEmployeeStatus(): string
    {
        return 'all';
    }

    /** Sr. No. order (employees without one last, by code), as in every other list. */
    public function defaultSort(): array
    {
        return ['serial_no', 'asc'];
    }

    public function meta(): array
    {
        return [
            'key' => $this->key(),
            'label' => $this->label(),
            'description' => $this->description(),
            'icon' => $this->icon(),
            'category' => $this->category(),
            'period' => $this->period(),
            'period_label' => $this->periodLabel(),
            'filters' => $this->filterKeys(),
            'default_employee_status' => $this->defaultEmployeeStatus(),
            'default_sort' => $this->defaultSort(),
            'columns' => $this->columns(),
        ];
    }

    protected static function col(string $label, string $type = 'text', bool $default = false, string $section = 'Employee'): array
    {
        return ['label' => $label, 'type' => $type, 'default' => $default, 'section' => $section];
    }

    /** Common employee columns most datasets start with. */
    protected function employeeColumns(array $defaults = ['employee_code', 'employee_name', 'department']): array
    {
        $columns = [
            // The stored sequence number (the order); the Sr. No. column counts 1, 2, 3… by itself.
            'serial_no' => self::col('Seq. No.'),
            'employee_code' => self::col('Emp. Code'),
            'employee_name' => self::col('Employee Name'),
            'department' => self::col('Department'),
            'employee_category' => self::col('Employee Category'),
            'designation' => self::col('Designation'),
            'uan_number' => self::col('UAN'),
            'pf_member_id' => self::col('PF Member ID'),
            'pan_number' => self::col('PAN'),
            'esic_ip_number' => self::col('ESIC IP No.'),
            'payment_mode' => self::col('Payment Mode'),
            // One name per bank (HDFC, ICICI…) from the IFSC or the bank name, to group by bank.
            'bank_group' => self::col('Bank (short)'),
            'bank_name' => self::col('Bank'),
            'bank_account_number' => self::col('Bank Account'),
            'bank_ifsc' => self::col('IFSC'),
            'joining_date' => self::col('Joining Date', 'date'),
            'employee_status' => self::col('Employee Status'),
        ];

        foreach ($defaults as $key) {
            $columns[$key]['default'] = true;
        }

        return $columns;
    }

    protected function employeeValues(?Employee $employee): array
    {
        return [
            'serial_no' => optional($employee)->serial_no,
            'employee_code' => optional($employee)->employee_code,
            'employee_name' => optional($employee)->name,
            'department' => optional(optional($employee)->department)->name,
            'employee_category' => optional(optional($employee)->category)->name,
            'designation' => optional($employee)->designation,
            'uan_number' => optional($employee)->uan_number,
            'pf_member_id' => optional($employee)->pf_member_id,
            'pan_number' => optional($employee)->pan_number,
            'esic_ip_number' => optional($employee)->esic_ip_number,
            'payment_mode' => $employee ? self::paymentModeLabel($employee->payment_mode) : null,
            'bank_group' => $employee ? \App\Support\BankName::group($employee->bank_name, $employee->bank_ifsc) : null,
            'bank_name' => optional($employee)->bank_name,
            'bank_account_number' => optional($employee)->bank_account_number,
            'bank_ifsc' => optional($employee)->bank_ifsc,
            'joining_date' => optional(optional($employee)->joining_date)->format('Y-m-d'),
            'employee_status' => $employee ? PayrollConstants::employeeStatusLabel($employee->status) : null,
        ];
    }

    protected static function paymentModeLabel($mode): string
    {
        return PayrollConstants::paymentModeOptions()[(int) $mode] ?? PayrollConstants::paymentModeOptions()[PayrollConstants::PAYMENT_BANK];
    }

    /**
     * Employee ids allowed by the department / category / employee / status filters,
     * or null when no employee filter is active (everyone).
     */
    protected function employeeIds(array $params): ?array
    {
        $status = $params['employee_status'] ?: $this->defaultEmployeeStatus();
        $query = Employee::query();
        $filtered = false;

        if (! empty($params['departments'])) {
            $query->whereIn('department_id', $params['departments']);
            $filtered = true;
        }
        if (! empty($params['employees'])) {
            $query->whereIn('id', $params['employees']);
            $filtered = true;
        }
        if (! empty($params['categories'])) {
            \App\Support\CategoryFilter::apply($query, $params['categories']);
            $filtered = true;
        }
        if ($status === 'working') {
            $query->whereIn('status', PayrollConstants::workingEmployeeStatuses());
            $filtered = true;
        } elseif ($status === 'separated') {
            $query->where('status', PayrollConstants::EMPLOYEE_SEPARATED);
            $filtered = true;
        }

        return $filtered ? $query->pluck('id')->all() : null;
    }

    protected function monthStart(string $month): Carbon
    {
        return Carbon::createFromFormat('Y-m', $month)->startOfMonth();
    }
}
