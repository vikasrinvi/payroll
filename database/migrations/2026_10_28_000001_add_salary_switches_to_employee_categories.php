<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an Employee Category allows in salary: paid leave on the Leave Pay Rule (e.g. ÷ 26 days), PF and ESIC.
 * All on by default, so every existing category and salary works as before until a box is unticked.
 */
class AddSalarySwitchesToEmployeeCategories extends Migration
{
    public function up()
    {
        Schema::table('employee_categories', function (Blueprint $table) {
            $table->boolean('leave_pay_rule')->default(true)->after('status')->comment('0 = paid leave on the month\'s days, not the Leave Pay Rule');
            $table->boolean('pf_applicable')->default(true)->after('leave_pay_rule')->comment('0 = no PF for this category');
            $table->boolean('esic_applicable')->default(true)->after('pf_applicable')->comment('0 = no ESIC for this category');
        });
    }

    public function down()
    {
        Schema::table('employee_categories', function (Blueprint $table) {
            $table->dropColumn(['leave_pay_rule', 'pf_applicable', 'esic_applicable']);
        });
    }
}
