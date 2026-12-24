<?php

namespace App\Models\Concerns;

use App\Support\CategoryAccess;

/**
 * A master that is the same for every Employee Category (departments, salary heads, PF / ESIC / PT rules,
 * formulas, leave types…): changing it changes every category's employees and salaries, so only an Internal
 * user may add, change or remove it. A category user can still read it.
 */
trait CompanyWideMaster
{
    public static function bootCompanyWideMaster(): void
    {
        $guard = function () {
            if (CategoryAccess::limited()) {
                abort(403, __('messages.rbac.company_master'));
            }
        };
        static::saving($guard);
        static::deleting($guard);
    }
}
