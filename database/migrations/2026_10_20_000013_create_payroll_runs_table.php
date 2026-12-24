<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePayrollRunsTable extends Migration
{
    public function up()
    {
        FastSchema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods')->cascadeOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedTinyInteger('status')->default(1)->comment('1 = Draft, 2 = Calculated, 3 = Paid');
            $table->timestamp('calculated_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['payroll_period_id', 'revision', 'is_live'], 'payroll_runs_payroll_period_id_revision_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('payroll_runs');
    }
}
