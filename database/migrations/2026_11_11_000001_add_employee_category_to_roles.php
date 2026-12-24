<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roles belong to an Employee Category (Field Staff → Admin, Finance…): their users see only that category's
 * employees. No category = Internal (Super Admin, Admin…): the whole software, every category. Existing roles
 * stay Internal, so nobody loses access.
 */
class AddEmployeeCategoryToRoles extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('roles', 'employee_category_id')) {
            return;
        }
        Schema::table('roles', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_category_id')->nullable()->after('name')->index();
        });
    }

    public function down()
    {
        if (! Schema::hasColumn('roles', 'employee_category_id')) {
            return;
        }
        Schema::table('roles', function (Blueprint $table) {
            $table->dropIndex(['employee_category_id']);
            $table->dropColumn('employee_category_id');
        });
    }
}
