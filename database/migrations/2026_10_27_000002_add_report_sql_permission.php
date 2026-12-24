<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reports → SQL Query has its own permission. No role gets it here: the admin role ("all permissions")
 * has it already; any other role gets it only when ticked in Roles & Permissions.
 */
class AddReportSqlPermission extends Migration
{
    private const CODE = 'payroll_reports.sql';

    public function up()
    {
        $exists = DB::table('permissions')->whereNull('deleted_at')->where('code', self::CODE)->exists();
        if (! $exists && DB::table('permissions')->whereNull('deleted_at')->exists()) {
            DB::table('permissions')->insert([
                'code' => self::CODE,
                'name' => config('payroll_permissions.permissions')[self::CODE] ?? self::CODE,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down()
    {
        $ids = DB::table('permissions')->where('code', self::CODE)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
}
