<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Separate permissions for Salary Heads, Quick Salary, Quick Attendance and Payslips (before, they
 * followed Salary Master, Attendance and Payroll). Every role keeps what it could do: a role with
 * the old permission gets the new one too. A fresh install gets them from RbacSeeder.
 */
class AddScreenPermissions extends Migration
{
    /** new permission => the permission it came from */
    private const FROM = [
        'salary_heads.view' => 'salary_master.view',
        'salary_heads.manage' => 'salary_master.manage',
        'quick_salary.view' => 'salary_master.view',
        'quick_salary.manage' => 'salary_master.manage',
        'quick_attendance.view' => 'attendance.view',
        'quick_attendance.manage' => 'attendance.manage',
        'payslips.view' => 'payroll.view',
        'payslips.print' => 'payroll.view',
    ];

    public function up()
    {
        $now = now();
        $names = config('payroll_permissions.permissions');
        $live = function () {
            return DB::table('permissions')->whereNull('deleted_at');
        };
        if (! $live()->exists()) {
            return; // fresh install: RbacSeeder adds every permission
        }

        foreach (self::FROM as $code => $from) {
            $id = $live()->where('code', $code)->value('id')
                ?: DB::table('permissions')->insertGetId(['code' => $code, 'name' => $names[$code] ?? $code, 'created_at' => $now, 'updated_at' => $now]);
            $fromId = $live()->where('code', $from)->value('id');
            if (! $fromId) {
                continue;
            }
            $have = DB::table('permission_role')->where('permission_id', $id)->pluck('role_id')->all();
            $rows = DB::table('permission_role')->where('permission_id', $fromId)->whereNotIn('role_id', $have)->pluck('role_id')
                ->map(function ($roleId) use ($id, $now) {
                    return ['role_id' => $roleId, 'permission_id' => $id, 'created_at' => $now, 'updated_at' => $now];
                })->all();
            if ($rows) {
                DB::table('permission_role')->insert($rows);
            }
        }
    }

    public function down()
    {
        $ids = DB::table('permissions')->whereIn('code', array_keys(self::FROM))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
}
