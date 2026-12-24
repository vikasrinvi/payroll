<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePayrollPeriodsTable extends Migration
{
    public function up()
    {
        FastSchema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->string('period_key', 7);
            $table->date('start_date');
            $table->date('end_date');
            $table->date('pay_date')->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1 = Open, 2 = Closed');
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['period_key', 'is_live'], 'payroll_periods_period_key_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('payroll_periods');
    }
}
