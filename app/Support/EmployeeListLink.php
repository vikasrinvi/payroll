<?php

namespace App\Support;

/**
 * Link to the Employees list with filters already picked (a department, grade or category row of a
 * master opens the employees it counts). The default category is cleared unless one is given, so the
 * list shows exactly the employees the count says.
 */
class EmployeeListLink
{
    /** $filters: filter name => value(s), e.g. ['grade' => 3]. Null when the user cannot see Employees. */
    public static function url(array $filters): ?string
    {
        if (! optional(auth()->user())->canAccess('employees.view')) {
            return null;
        }
        $filters += ['category' => ['']];
        // f_name[]=value, the same shape the list's own filter form sends (public/js/server-table.js reads it).
        $parts = [];
        foreach ($filters as $name => $values) {
            foreach ((array) $values as $value) {
                $parts[] = rawurlencode('f_' . $name . '[]') . '=' . rawurlencode((string) $value);
            }
        }

        return route('employees.index', ['employees' => implode('&', $parts)]);
    }
}
