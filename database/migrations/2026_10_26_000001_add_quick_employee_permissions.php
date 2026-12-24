<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Quick Employee has its own permissions. A role that can see employees can open it; a role that can
 * add employees can add and change them there. A fresh install gets them from RbacSeeder.
 */
class AddQuickEmployeePermissions extends Migration
{
    /** new permission => the permission it comes from */
    private const FROM = [
        'quick_employee.view' => 'employees.view',
        'quick_employee.manage' => 'employees.create',
    ];

    public function up()
    {
        $now = now();
        $names = config('payroll_permissions.permissions');
        $live = function () {
            return DB::table('permissions')->whereNull('deleted_at');
        };
        if (! $live()->exists()) {
            return;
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
