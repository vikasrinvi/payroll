<?php

use App\Models\PayrollEmployee;
use App\Support\PayrollConstants;
use App\Support\PayslipData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A transferred salary keeps its payslip as it was when transferred, so later changes to salary heads,
 * the employee or attendance never change a payslip already paid. Salaries already transferred are
 * frozen now, as they show today. (A fresh install gets the column from the create migration.)
 */
class AddPayslipSnapshotToPayrollEmployees extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('payroll_employees', 'payslip_snapshot')) {
            Schema::table('payroll_employees', function (Blueprint $table) {
                $table->json('payslip_snapshot')->nullable()->after('settled_at')->comment('Payslip as it was when transferred; never changes after');
            });
        }

        PayrollEmployee::where('status', PayrollConstants::PAYROLL_PAID)->whereNull('payslip_snapshot')
            ->with(['employee.company', 'run.period', 'items'])
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    PayrollEmployee::whereKey($row->id)->update(['payslip_snapshot' => json_encode(PayslipData::build($row))]);
                }
            });
    }

    public function down()
    {
        if (Schema::hasColumn('payroll_employees', 'payslip_snapshot')) {
            Schema::table('payroll_employees', function (Blueprint $table) {
                $table->dropColumn('payslip_snapshot');
            });
        }
    }
}
