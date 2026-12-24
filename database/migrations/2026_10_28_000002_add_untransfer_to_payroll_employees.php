<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Untransfer: a transferred salary can be taken back once (after the user's password is checked). It keeps
 * its amounts as paid; when and by whom is kept here. Its own permission, given to no role here (admin has
 * "all permissions"; others get it when ticked in Roles & Permissions). Nothing existing changes.
 */
class AddUntransferToPayrollEmployees extends Migration
{
    private const PERMISSION = 'payroll.untransfer';

    public function up()
    {
        Schema::table('payroll_employees', function (Blueprint $table) {
            $table->timestamp('untransferred_at')->nullable()->after('settled_at')->comment('Set once when a transferred salary was taken back (only once)');
            $table->foreignId('untransferred_by')->nullable()->after('untransferred_at')->constrained('users')->nullOnDelete();
        });

        $live = DB::table('permissions')->whereNull('deleted_at');
        if ((clone $live)->exists() && ! (clone $live)->where('code', self::PERMISSION)->exists()) {
            DB::table('permissions')->insert([
                'code' => self::PERMISSION,
                'name' => config('payroll_permissions.permissions')[self::PERMISSION] ?? self::PERMISSION,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down()
    {
        Schema::table('payroll_employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('untransferred_by');
            $table->dropColumn('untransferred_at');
        });
        $ids = DB::table('permissions')->where('code', self::PERMISSION)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
}
