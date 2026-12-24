<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Which ONE side-menu entry lights up for a page: its own entry, else the entry whose route family matches
 * most closely (payroll.quick-adjust → Salary Register "payroll.*", not Payslips "payroll.payslips.*").
 */
class ActiveMenu
{
    public static function route(array $navSections, ?string $currentRoute): ?string
    {
        $currentRoute = (string) $currentRoute;
        $routes = collect($navSections)->pluck('items')->flatten(1)->flatMap(function ($entry) {
            return array_merge([$entry['route']], array_column($entry['children'] ?? [], 'route'));
        })->unique()->values();
        if ($routes->contains($currentRoute)) {
            return $currentRoute;
        }

        $best = null;
        $bestLength = -1;
        foreach ($routes as $candidate) {
            // "payroll.payslips.index" → family "payroll.payslips"; "dashboard" → "dashboard".
            $family = Str::contains($candidate, '.') ? Str::beforeLast($candidate, '.') : $candidate;
            $matches = $currentRoute === $family || Str::startsWith($currentRoute, $family . '.');
            if ($matches && strlen($family) > $bestLength) {
                $best = $candidate;
                $bestLength = strlen($family);
            }
        }

        return $best;
    }
}
