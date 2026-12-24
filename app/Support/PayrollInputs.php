<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A short stamp of everything a salary is worked out from (attendance, Salary Master, heads, rules,
 * loans, corrections, settings…): per table the row count and a checksum of every row's id and last
 * change, so an edit to any one row shows. A draft run stores the stamp it was calculated with; a
 * different stamp now means something changed since and the run is
 * calculated again when the Salary Register or the run is opened.
 */
class PayrollInputs
{
    public const TABLES = [
        'attendance_entries', 'companies', 'departments', 'employee_loans', 'employee_salary_rates', 'employees',
        'final_settlements', 'holidays', 'leave_adjustments', 'leave_pay_rules', 'leave_requests', 'leave_types',
        'payroll_components', 'professional_tax_slabs', 'salary_adjustments', 'salary_heads', 'salary_treatments',
        'settings', 'statutory_payroll_rules', 'wage_bases',
    ];

    public static function fingerprint(): string
    {
        // Soft-deleted rows are counted too: deleting one changes its updated_at.
        $sql = implode(' UNION ALL ', array_map(function ($table) {
            return "SELECT '{$table}' AS t, COUNT(*) AS c, BIT_XOR(CRC32(CONCAT(id, '|', COALESCE(updated_at, '')))) AS x FROM `{$table}`";
        }, self::TABLES));

        return md5(json_encode(DB::select($sql)));
    }
}
