<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\AttendanceEntry;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollComponent;
use App\Models\PayrollEmployee;
use App\Models\ReportTemplate;
use App\Models\Role;
use App\Models\SalaryHead;
use App\Models\Setting;
use App\Models\StatutoryPayrollRule;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Activity log: who did what, when, and what each field was before / after.
 *
 * Record changes come from model events and are collected during the request, so
 * several saves of one record (or many attendance days of one employee) become a
 * single entry; they are written when the request ends (flush()). Actions such as
 * "salary transferred" or "report downloaded" are written straight away (log()).
 */
class ActivityLogger
{
    /** Tracked models: module, and fields that are noise (ids, timestamps, legacy copies). */
    public const MODELS = [
        Employee::class => ['module' => 'employees', 'ignore' => ['company_id', 'user_id', 'address', 'permanent_address']],
        Department::class => ['module' => 'organization', 'ignore' => ['company_id']],
        Designation::class => ['module' => 'organization', 'ignore' => ['company_id']],
        \App\Models\Grade::class => ['module' => 'organization', 'ignore' => []],
        \App\Models\EmployeeCategory::class => ['module' => 'organization', 'ignore' => []],
        EmployeeSalaryRate::class => ['module' => 'salary_master', 'ignore' => []],
        \App\Models\SalaryHead::class => ['module' => 'salary_master', 'ignore' => []],
        AttendanceEntry::class => ['module' => 'attendance', 'ignore' => []],
        Holiday::class => ['module' => 'holidays', 'ignore' => ['company_id', 'category_key']],
        LeaveType::class => ['module' => 'leaves', 'ignore' => ['company_id']],
        LeaveRequest::class => ['module' => 'leaves', 'ignore' => ['message_body', 'notify_user_ids']],
        \App\Models\LeaveAdjustment::class => ['module' => 'leaves', 'ignore' => ['created_by']],
        \App\Models\SalaryAdjustment::class => ['module' => 'payroll', 'ignore' => ['created_by', 'payroll_employee_id']],
        PayrollEmployee::class => ['module' => 'payroll', 'only' => ['status', 'working_days', 'payable_days', 'lop_days', 'paid_leave_days', 'absent_days', 'gross_pay', 'total_deductions', 'net_pay'], 'skip_create' => true],
        PayrollComponent::class => ['module' => 'payroll_setup', 'ignore' => ['meta']],
        StatutoryPayrollRule::class => ['module' => 'payroll_setup', 'ignore' => []],
        \App\Models\ProfessionalTaxSlab::class => ['module' => 'payroll_setup', 'ignore' => []],
        \App\Models\EmployeeLoan::class => ['module' => 'payroll', 'ignore' => []],
        \App\Models\FinalSettlement::class => ['module' => 'payroll', 'ignore' => ['meta']],
        SalaryHead::class => ['module' => 'payroll_setup', 'ignore' => []],
        User::class => ['module' => 'users', 'ignore' => ['remember_token', 'email_verified_at', 'avatar_path']],
        Role::class => ['module' => 'users', 'ignore' => []],
        Setting::class => ['module' => 'settings', 'ignore' => ['type']],
        \App\Models\CategorySetting::class => ['module' => 'settings', 'ignore' => ['employee_category_id']],
        ReportTemplate::class => ['module' => 'reports', 'ignore' => ['created_by']],
    ];

    private const ALWAYS_IGNORED = ['id', 'created_at', 'updated_at', 'created_by', 'updated_by', 'deleted_by', 'deleted_at', 'is_live'];

    private const LABELS = [
        'employee_code' => 'Emp. Code', 'uan_number' => 'UAN', 'pf_member_id' => 'PF Member ID', 'pan_number' => 'PAN',
        'esic_ip_number' => 'ESIC IP No.', 'bank_ifsc' => 'IFSC', 'bank_account_number' => 'Bank Account',
        'pf_applicable' => 'PF', 'esic_applicable' => 'ESIC', 'income_tax_applicable' => 'TDS',
        'gross_pay' => 'Gross Pay', 'total_deductions' => 'Deductions', 'net_pay' => 'Net Pay',
        'lop_days' => 'LOP Days', 'attendance_date' => 'Date', 'leave_day_part' => 'Leave Day',
        'is_paid' => 'Paid Leave', 'grade_id' => 'Grade', 'employee_category_id' => 'Category', 'reporting_to_id' => 'Reports To', 'payment_mode' => 'Salary Paid By', 'weekly_off_day' => 'Weekly Off', 'permanent_address' => 'Permanent Address', 'address' => 'Present Address', 'is_dealer_employee' => 'Dealer Employee', 'from_month' => 'Corrected Month', 'apply_month' => 'Adjusted In', 'pf_rule_id' => 'PF Rule', 'is_active' => 'Active', 'wage_ceiling' => 'Wage Ceiling', 'salary_head_id' => 'Head', 'rate' => 'Rate (% of Basic)', 'add_deduct' => 'Add / Deduct', 'is_other' => 'Shown in Other',
    ];

    private const MONEY_FIELDS = [
        'gross_pay', 'total_deductions', 'net_pay', 'wage_ceiling', 'amount',
    ];

    /** @var array key => pending entry */
    private $pending = [];

    private array $lookups = [];

    /** > 0 while a trial calculation runs (nothing it does is real, so nothing is logged). */
    private int $paused = 0;

    /** Background jobs running now (they log like the page they came from; see inJob()). */
    private int $jobs = 0;

    public function enabled(): bool
    {
        // Console commands (imports, cleanups) are not logged; a background job (queue worker) is.
        return $this->paused === 0 && (! app()->runningInConsole() || app()->runningUnitTests() || $this->jobs > 0);
    }

    /**
     * Runs a background job's work with logging on, as the user who started it, and writes its log at the
     * end (a web request writes its log when it ends; a queue worker never "ends" per job).
     */
    public function inJob(callable $callback)
    {
        $this->jobs++;
        try {
            return $callback();
        } finally {
            $this->jobs--;
            $this->flush();
        }
    }

    public function withoutLogging(callable $callback)
    {
        $this->paused++;
        try {
            return $callback();
        } finally {
            $this->paused--;
        }
    }

    // ---------------------------------------------------------------- model events

    public function modelEvent(Model $model, string $event): void
    {
        $config = self::MODELS[get_class($model)] ?? null;
        if (! $config || ! $this->enabled() || ($event === 'created' && ! empty($config['skip_create']))) {
            return;
        }

        if ($model instanceof AttendanceEntry) {
            $this->attendanceEvent($model, $event);

            return;
        }
        if ($model instanceof EmployeeSalaryRate) {
            $this->salaryRateEvent($model, $event);

            return;
        }

        $fields = $event === 'updated' ? array_keys($model->getChanges()) : array_keys($model->getAttributes());
        $fields = array_values(array_filter($fields, function ($field) use ($config) {
            return ! in_array($field, self::ALWAYS_IGNORED, true)
                && ! in_array($field, $config['ignore'] ?? [], true)
                && (! isset($config['only']) || in_array($field, $config['only'], true));
        }));

        $changes = [];
        foreach ($fields as $field) {
            $old = $event === 'created' ? null : $model->getOriginal($field);
            $new = $event === 'deleted' ? null : $model->getAttribute($field);
            if ($field === 'password') {
                $changes[$this->label($field)] = ['', __('activity.password_changed')];
                continue;
            }
            $oldText = $this->value($model, $field, $old);
            $newText = $this->value($model, $field, $new);
            if ($oldText !== $newText) {
                $changes[$this->label($field)] = [$oldText, $newText];
            }
        }

        if ($event === 'updated' && ! $changes) {
            return;
        }

        $this->queue(get_class($model) . ':' . $model->getKey(), [
            'module' => $config['module'],
            'action' => $event,
            'subject_type' => class_basename($model),
            'subject_id' => $model->getKey(),
            'subject_label' => $this->subjectLabel($model),
            'changes' => $changes,
        ]);
    }

    /** Extra before/after values for a record (e.g. salary heads stored in a pivot table). */
    public function extraChanges(Model $model, array $changes): void
    {
        $config = self::MODELS[get_class($model)] ?? null;
        $changes = array_filter($changes, function ($pair) {
            return $pair[0] !== $pair[1];
        });
        if (! $config || ! $changes || ! $this->enabled()) {
            return;
        }

        $this->queue(get_class($model) . ':' . $model->getKey(), [
            'module' => $config['module'],
            'action' => 'updated',
            'subject_type' => class_basename($model),
            'subject_id' => $model->getKey(),
            'subject_label' => $this->subjectLabel($model),
            'changes' => $changes,
        ]);
    }

    /** All attendance days of one employee in one month that change in a request become one entry. */
    private function attendanceEvent(AttendanceEntry $entry, string $event): void
    {
        $date = Carbon::parse($event === 'deleted' ? $entry->getOriginal('attendance_date') : $entry->attendance_date);
        $employeeId = (int) ($entry->employee_id ?: $entry->getOriginal('employee_id'));
        $before = $event === 'created' ? __('activity.not_marked') : $this->attendanceText($entry->getOriginal('status'), $entry->getOriginal('leave_type_id'), $entry->getOriginal('leave_day_part'));
        $after = $event === 'deleted' ? __('activity.not_marked') : $this->attendanceText($entry->status, $entry->leave_type_id, $entry->leave_day_part);
        if ($before === $after) {
            return;
        }
        // Sundays / holidays filled in automatically are not someone's change.
        if ($event === 'created' && in_array((int) $entry->status, [PayrollConstants::ATTENDANCE_WEEKLY_OFF, PayrollConstants::ATTENDANCE_HOLIDAY], true)) {
            return;
        }

        $employee = $this->employeeName($employeeId);
        $this->queue('attendance:' . $employeeId . ':' . $date->format('Y-m'), [
            'module' => 'attendance',
            'action' => 'updated',
            'subject_type' => 'Employee',
            'subject_id' => $employeeId,
            'subject_label' => __('activity.attendance_label', ['employee' => $employee, 'month' => $date->format('M Y')]),
            'changes' => [$date->format('d M Y (D)') => [$before, $after]],
        ]);
    }

    /** All salary rates of one employee changed in a request become one entry: each head with its amount and end. */
    private function salaryRateEvent(EmployeeSalaryRate $rate, string $event): void
    {
        $employeeId = (int) ($rate->employee_id ?: $rate->getOriginal('employee_id'));
        $head = $this->lookup(\App\Models\SalaryHead::class, (int) ($rate->salary_head_id ?: $rate->getOriginal('salary_head_id')), 'name') ?: __('activity.blank');
        $text = function ($amount, $percent) {
            if ($percent !== null && $percent !== '') {
                return rtrim(rtrim(number_format((float) $percent, 3), '0'), '.') . '% of Basic';
            }

            return $amount === null || $amount === '' ? __('activity.blank') : \App\Support\Money::format((float) $amount);
        };
        $day = function ($date) {
            return $date ? Carbon::parse($date)->format('d M Y') : __('activity.running');
        };
        $before = $event === 'created' ? __('activity.blank') : $text($rate->getOriginal('amount'), $rate->getOriginal('rate'));
        $after = $event === 'deleted' ? __('activity.blank') : $text($rate->amount, $rate->rate);

        $changes = [];
        if ($before !== $after) {
            $changes[$head] = [$before, $after];
        }
        if ($event === 'updated' && $rate->wasChanged('effective_from')) {
            $changes[$head . ' ' . __('activity.from')] = [$day($rate->getOriginal('effective_from')), $day($rate->effective_from)];
        }
        if (($event === 'updated' && $rate->wasChanged('effective_to')) || ($event === 'created' && $rate->effective_to)) {
            $changes[$head . ' ' . __('activity.ends')] = [$event === 'created' ? '' : $day($rate->getOriginal('effective_to')), $day($rate->effective_to)];
        }
        if (! $changes) {
            return;
        }

        $this->queue('salary:' . $employeeId, [
            'module' => 'salary_master',
            'action' => $event,
            'subject_type' => 'Employee',
            'subject_id' => $employeeId,
            'subject_label' => __('activity.salary_label', ['employee' => $this->employeeName($employeeId)]),
            'changes' => $changes,
        ]);
    }

    /**
     * @param  int|string|null  $status
     * @param  int|null  $leaveTypeId
     * @param  string|null  $part
     */
    private function attendanceText($status, $leaveTypeId, $part): string
    {
        if ($status === null) {
            return __('activity.not_marked');
        }
        $text = PayrollConstants::attendanceStatusLabel((int) $status);
        if ((int) $status === PayrollConstants::ATTENDANCE_LEAVE) {
            $type = $leaveTypeId ? $this->lookup(LeaveType::class, (int) $leaveTypeId, 'code') : null;
            $half = in_array($part, ['first_half', 'second_half'], true) ? ', ' . ($part === 'first_half' ? '1st half' : '2nd half') : '';
            $text .= $type || $half ? ' (' . trim(($type ?: '') . $half, ', ') . ')' : '';
        } elseif ((int) $status === PayrollConstants::ATTENDANCE_ABSENT && in_array($part, ['first_half', 'second_half'], true)) {
            $text .= ' (half day)';
        }

        return $text;
    }

    /** Merges with an earlier change of the same record in this request (first "before", last "after"). */
    private function queue(string $key, array $entry): void
    {
        if (! isset($this->pending[$key])) {
            $this->pending[$key] = $entry;

            return;
        }

        $current = &$this->pending[$key];
        if ($current['action'] === 'created' && $entry['action'] === 'deleted') {
            unset($this->pending[$key]);

            return;
        }
        foreach ($entry['changes'] as $field => [$old, $new]) {
            $current['changes'][$field] = [isset($current['changes'][$field]) ? $current['changes'][$field][0] : $old, $new];
        }
        if ($current['action'] !== 'created') {
            $current['action'] = $entry['action'] === 'deleted' ? 'deleted' : $current['action'];
        }
        $current['subject_label'] = $entry['subject_label'] ?: $current['subject_label'];
    }

    /** Writes the collected record changes. Called when the request ends. */
    public function flush(): void
    {
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as $entry) {
            $entry['changes'] = array_filter($entry['changes'], function ($pair) {
                return $pair[0] !== $pair[1];
            });
            if ($entry['action'] === 'updated' && ! $entry['changes']) {
                continue;
            }
            $this->write($entry);
        }
    }

    // ---------------------------------------------------------------- direct actions

    /** An action that is not a plain record change, written straight away. */
    public function log(string $module, string $action, ?string $label = null, array $meta = [], ?Model $subject = null, array $changes = [], ?User $user = null): ?ActivityLog
    {
        if (! $this->enabled()) {
            return null;
        }

        return $this->write([
            'module' => $module,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject ? $subject->getKey() : null,
            'subject_label' => $label ?? ($subject ? $this->subjectLabel($subject) : null),
            'changes' => $changes,
            'meta' => $meta,
            'user' => $user,
        ]);
    }

    /** Same user doing the same thing again within a few minutes updates the earlier entry (e.g. report re-runs). */
    public function logOnce(string $module, string $action, string $label, array $meta = [], int $minutes = 5): ?ActivityLog
    {
        if (! $this->enabled()) {
            return null;
        }

        $recent = ActivityLog::where('user_id', Auth::id())
            ->where('module', $module)
            ->where('action', $action)
            ->where('subject_label', $label)
            ->where('created_at', '>=', now()->subMinutes($minutes))
            ->latest('id')
            ->first();

        if ($recent) {
            $recent->update(['meta' => $meta, 'created_at' => now()]);

            return $recent;
        }

        return $this->log($module, $action, $label, $meta);
    }

    /** Something the system did by itself (e.g. probation over -> Active): no user is named. */
    public function logSystem(string $module, string $action, ?Model $subject = null, array $changes = [], array $meta = []): ?ActivityLog
    {
        if (! $this->enabled()) {
            return null;
        }

        return $this->write([
            'module' => $module,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject ? $subject->getKey() : null,
            'subject_label' => $subject ? $this->subjectLabel($subject) : null,
            'changes' => $changes,
            'meta' => $meta,
            'system' => true,
        ]);
    }

    private function write(array $entry): ActivityLog
    {
        $user = ! empty($entry['system']) ? null : ($entry['user'] ?? Auth::user());
        $request = app()->bound('request') ? request() : null;
        $action = __('activity.actions.' . $entry['action']);
        $subject = $entry['subject_type'] ? __('activity.subjects.' . $entry['subject_type']) : '';

        return ActivityLog::create([
            'user_id' => optional($user)->id,
            'user_name' => $entry['user_name'] ?? (! empty($entry['system']) ? __('activity.system') : optional($user)->name),
            'module' => $entry['module'],
            'action' => $entry['action'],
            'subject_type' => $entry['subject_type'],
            'subject_id' => $entry['subject_id'],
            'subject_label' => $entry['subject_label'] ? mb_substr($entry['subject_label'], 0, 255) : null,
            'category_ids' => self::hasCategoryColumn() ? self::categoryIdsFor($entry['subject_type'], $entry['subject_id'], $user) : null,
            'description' => mb_substr(trim(__('activity.describe', [
                'action' => $action,
                'subject' => $subject ?: '',
                'label' => $entry['subject_label'] ?: '',
            ]), ' :'), 0, 500),
            'changes' => $entry['changes'] ?: null,
            'meta' => ($entry['meta'] ?? []) ?: null,
            'ip_address' => optional($request)->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            'created_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------- category of an entry

    /** Whether migration 2026_11_13_000003 has run (activity_logs.category_ids). */
    public static function hasCategoryColumn(): bool
    {
        static $has = null;
        if ($has === null) {
            $has = \Illuminate\Support\Facades\Schema::hasColumn('activity_logs', 'category_ids');
        }

        return $has;
    }

    /**
     * The Employee Categories an entry is about: its employee's (directly, or a record of that employee such
     * as leave, salary or a loan), a holiday's, a role's or a user's category, a category setting's, and the
     * category of the user who did it. A category user's Activity Log shows only the entries with their
     * category (and their own). Null = none: company-wide, seen by Internal users only.
     */
    public static function categoryIdsFor(?string $subjectType, $subjectId, ?User $actor): ?array
    {
        $ids = [];
        $class = $subjectType ? 'App\\Models\\' . $subjectType : null;
        if ($class && $subjectId && class_exists($class) && is_subclass_of($class, Model::class)) {
            $subject = $class::withoutGlobalScopes()->find($subjectId);
            if ($subject instanceof Employee) {
                $ids[] = $subject->employee_category_id;
            } elseif ($subject instanceof Holiday) {
                $ids = \App\Support\HolidayCalendar::hasCategory() ? $subject->categoryIds() : [];
            } elseif ($subject && in_array(\App\Models\Concerns\HasEmployeeCategories::class, class_uses_recursive($subject), true)) {
                // A salary head or formula rule of some categories (none = everyone's: Internal only).
                $ids = $subject->categoryIds();
            } elseif ($subject instanceof Role || $subject instanceof \App\Models\CategorySetting) {
                $ids[] = $subject->employee_category_id;
            } elseif ($subject instanceof User) {
                $ids[] = $subject->categoryLimit();
            } elseif ($subject && $subject->getAttribute('employee_id')) {
                $ids[] = Employee::withoutGlobalScopes()->whereKey($subject->getAttribute('employee_id'))->value('employee_category_id');
            }
        }
        if ($actor) {
            $ids[] = $actor->categoryLimit();
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        sort($ids);

        return $ids ?: null;
    }

    // ---------------------------------------------------------------- display values

    private function label(string $field): string
    {
        return self::LABELS[$field] ?? ucwords(str_replace('_', ' ', preg_replace('/_id$/', '', $field)));
    }

    /**
     * @param  mixed  $value
     */
    private function value(Model $model, string $field, $value): string
    {
        if ($value === null || $value === '') {
            return __('activity.blank');
        }
        if ($value instanceof CarbonInterface) {
            return $value->format('d M Y');
        }
        if ($field === 'status') {
            return $this->statusText($model, $value);
        }
        if (is_bool($value) || preg_match('/(_applicable|^is_|^shared$)/', $field)) {
            return $value ? 'Yes' : 'No';
        }
        if (in_array($field, self::MONEY_FIELDS, true)) {
            return Money::format((float) $value);
        }
        if (preg_match('/_date$|^effective_(from|to)$/', $field)) {
            return Carbon::parse($value)->format('d M Y');
        }

        $related = [
            'department_id' => [Department::class, 'name'],
            'leave_type_id' => [LeaveType::class, 'name'],
            'pf_rule_id' => [StatutoryPayrollRule::class, 'name'],
            'salary_head_id' => [\App\Models\SalaryHead::class, 'name'],
            'grade_id' => [\App\Models\Grade::class, 'name'],
            'employee_category_id' => [\App\Models\EmployeeCategory::class, 'name'],
            'reporting_to_id' => [Employee::class, 'name'],
        ];
        if ($field === 'gender') {
            return PayrollConstants::genderLabel($value);
        }
        if (preg_match('/^(present|permanent)_state$/', $field)) {
            return PayrollConstants::indianStates()[$value] ?? (string) $value;
        }
        if ($field === 'weekly_off_day') {
            return WeeklyOff::DAYS[(int) $value] ?? (string) $value;
        }
        if ($field === 'payment_mode') {
            return PayrollConstants::paymentModeLabel($value);
        }
        if (isset($related[$field])) {
            return $this->lookup($related[$field][0], (int) $value, $related[$field][1]) ?: (string) $value;
        }
        if ($field === 'employee_id') {
            return $this->employeeName((int) $value);
        }
        if (is_array($value)) {
            return mb_substr(json_encode($value), 0, 300);
        }

        return mb_substr((string) $value, 0, 300);
    }

    /**
     * @param  int|string|null  $value
     */
    private function statusText(Model $model, $value): string
    {
        if ($model instanceof Employee) {
            return PayrollConstants::employeeStatusLabel($value);
        }
        if ($model instanceof LeaveRequest) {
            return PayrollConstants::leaveStatusLabel($value);
        }
        if ($model instanceof PayrollEmployee) {
            return PayrollConstants::payrollStatusLabel($value);
        }

        return PayrollConstants::statusLabel($value);
    }

    private function subjectLabel(Model $model): string
    {
        $original = function ($field) use ($model) {
            return $model->getAttribute($field) ?? $model->getOriginal($field);
        };

        switch (true) {
            case $model instanceof Employee:
                return trim($original('employee_code') . ' - ' . $original('name'), ' -');
            case $model instanceof EmployeeSalaryRate:
                return $this->employeeName((int) $original('employee_id')) . ' – ' . $this->lookup(\App\Models\SalaryHead::class, (int) $original('salary_head_id'), 'name')
                    . ' (from ' . Carbon::parse($original('effective_from'))->format('d M Y') . ')';
            case $model instanceof PayrollEmployee:
                $period = optional(optional($model->run)->period)->period_key;

                return $this->employeeName((int) $original('employee_id')) . ($period ? ' – ' . Carbon::createFromFormat('Y-m', $period)->format('M Y') : '');
            case $model instanceof LeaveRequest:
                return $this->employeeName((int) $original('employee_id')) . ' – ' . Carbon::parse($original('start_date'))->format('d M') . ' to ' . Carbon::parse($original('end_date'))->format('d M Y');
            case $model instanceof \App\Models\LeaveAdjustment:
                return $this->employeeName((int) $original('employee_id')) . ' – ' . $this->lookup(LeaveType::class, (int) $original('leave_type_id'), 'code') . ' ' . $original('year');
            case $model instanceof \App\Models\SalaryAdjustment:
                return $this->employeeName((int) $original('employee_id')) . ' – ' . Carbon::createFromFormat('Y-m', (string) $original('from_month'))->format('M Y');
            case $model instanceof Holiday:
                return $original('name') . ' (' . Carbon::parse($original('holiday_date'))->format('d M Y') . ')';
            case $model instanceof Designation:
                return (string) $original('title');
            case $model instanceof User:
                return $original('name') . ' (' . $original('email') . ')';
            case $model instanceof Setting:
                return (string) $original('key');
            case $model instanceof \App\Models\CategorySetting:
                return $original('key') . ' (' . $this->lookup(\App\Models\EmployeeCategory::class, (int) $original('employee_category_id'), 'name') . ')';
            case $model instanceof StatutoryPayrollRule:
                return strtoupper((string) $original('rule_type')) . ' – ' . $original('name');
            default:
                return trim(($original('code') ? $original('code') . ' - ' : '') . ($original('name') ?? ('#' . $model->getKey())));
        }
    }

    private function employeeName(int $id): string
    {
        if (! $id) {
            return '-';
        }
        $key = 'employee:' . $id;
        if (! array_key_exists($key, $this->lookups)) {
            $employee = Employee::find($id, ['id', 'employee_code', 'name']);
            $this->lookups[$key] = $employee ? $employee->employee_code . ' - ' . $employee->name : '#' . $id;
        }

        return $this->lookups[$key];
    }

    private function lookup(string $class, int $id, string $column): ?string
    {
        $key = $class . ':' . $id . ':' . $column;
        if (! array_key_exists($key, $this->lookups)) {
            $this->lookups[$key] = $class::whereKey($id)->value($column);
        }

        return $this->lookups[$key];
    }
}
