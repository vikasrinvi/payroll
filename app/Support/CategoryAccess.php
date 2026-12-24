<?php

namespace App\Support;

use App\Models\Employee;
use Illuminate\Support\Facades\Auth;

/**
 * Category-wise access. A role belongs to one Employee Category (Field Staff → Admin, Finance…) or to
 * Internal (no category: Super Admin, Admin… who run the whole software). A user has one role, so a user
 * of a category role sees and changes only that category's employees (and their own employee record) —
 * on every list, sheet, report, payslip, export, dashboard and background task. Internal users, and work
 * with nobody signed in (daily jobs, artisan), see everything.
 */
class CategoryAccess
{
    /**
     * Permissions only Internal roles may have: they reach past any category (raw SQL, bulk import), or change
     * a master that every category shares (organization masters, statutory rules). Salary heads and formula
     * rules can be one category's (App\Models\Concerns\HasEmployeeCategories): a category user manages those.
     * The Activity Log is not one of them either: a category user sees only their category's entries there.
     */
    public const INTERNAL_ONLY = [
        'payroll_reports.sql', 'imports.manage', 'organization.manage', 'payroll_rules.manage',
    ];

    /** Not a category id: a user with no role sees no employee but their own. */
    public const NOTHING = 0;

    /** @var int */
    private static $paused = 0;

    /** The one category the signed-in user is limited to, or null for every category. */
    public static function limit(): ?int
    {
        if (self::$paused > 0) {
            return null;
        }
        $user = Auth::user();

        return $user ? $user->categoryLimit() : null;
    }

    public static function limited(): bool
    {
        return self::limit() !== null;
    }

    /** Part of every cache key (TableCache), so one category's rows are never shown to another. */
    public static function cacheKey(): string
    {
        $limit = self::limit();

        return $limit === null ? 'all' : 'cat:' . $limit . ':u' . Auth::id();
    }

    /**
     * Runs $work seeing every employee: for company-wide bookkeeping a category user's action needs
     * (the next employee code, a month's overall status), never for what is shown or changed.
     */
    public static function unlimited(callable $work)
    {
        self::$paused++;
        try {
            return $work();
        } finally {
            self::$paused--;
        }
    }

    /** Limits a query on employees to the user's category (plus their own employee record). */
    public static function applyToEmployees($query, string $table = 'employees'): void
    {
        $limit = self::limit();
        if ($limit === null) {
            return;
        }
        $userId = Auth::id();
        $query->where(function ($where) use ($table, $limit, $userId) {
            $where->where($table . '.employee_category_id', $limit);
            if ($userId) {
                $where->orWhere($table . '.user_id', $userId);
            }
        });
    }

    /** Limits a query on rows of employees (payroll_employees.employee_id…) to the employees the user sees. */
    public static function applyToEmployeeIds($query, string $column): void
    {
        if (! self::limited()) {
            return;
        }
        $query->whereIn($column, self::employeeIdQuery());
    }

    /** select id from employees the user sees (removed ones too, so their history stays). */
    public static function employeeIdQuery()
    {
        $query = \Illuminate\Support\Facades\DB::table('employees')->select('employees.id');
        self::applyToEmployees($query);

        return $query;
    }

    /** May the signed-in user see / change this employee? */
    public static function allowsEmployee(?Employee $employee): bool
    {
        $limit = self::limit();
        if ($limit === null) {
            return true;
        }
        if (! $employee) {
            return false;
        }

        return (int) $employee->employee_category_id === $limit
            || ($employee->user_id && (int) $employee->user_id === (int) Auth::id());
    }

    /** May the signed-in user see / change rows of this employee id? */
    public static function allowsEmployeeId($employeeId): bool
    {
        if (! self::limited()) {
            return true;
        }
        if (! $employeeId) {
            return false;
        }

        return self::employeeIdQuery()->where('employees.id', $employeeId)->exists();
    }

    /** Stops a change outside the user's category (403). */
    public static function deny(): void
    {
        abort(403, __('messages.rbac.other_category'));
    }
}
