<?php

use App\Models\EmployeeSalaryHistory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gross is no longer stored in Salary Master: it is always Basic + DA + Other + the earning
 * heads (EmployeeSalaryHistory::getGrossMonthlyAttribute), so it can never disagree with them.
 */
class DropGrossMonthlyFromEmployeeSalaryHistories extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('employee_salary_histories', 'gross_monthly')) {
            Schema::table('employee_salary_histories', function (Blueprint $table) {
                $table->dropColumn('gross_monthly');
            });
        }
    }

    public function down()
    {
        Schema::table('employee_salary_histories', function (Blueprint $table) {
            $table->decimal('gross_monthly', 12, 2)->default(0)->after('effective_to');
        });
        DB::statement('UPDATE employee_salary_histories SET gross_monthly = ' . EmployeeSalaryHistory::grossSql());
    }
}
