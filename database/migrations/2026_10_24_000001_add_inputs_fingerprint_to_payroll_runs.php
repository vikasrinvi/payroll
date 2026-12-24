<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the salary inputs looked like when a run was last calculated (see App\Support\PayrollInputs). */
class AddInputsFingerprintToPayrollRuns extends Migration
{
    public function up()
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('inputs_fingerprint', 32)->nullable()->after('calculated_at');
        });
    }

    public function down()
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn('inputs_fingerprint');
        });
    }
}
