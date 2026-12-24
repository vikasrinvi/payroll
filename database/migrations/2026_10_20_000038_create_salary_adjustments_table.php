<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSalaryAdjustmentsTable extends Migration
{
    public function up()
    {
        FastSchema::create('salary_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('from_month', 7)->comment('Y-m of the transferred salary being corrected');
            $table->string('apply_month', 7)->comment('Y-m of the salary that pays / recovers it');
            $table->decimal('amount', 12, 2)->comment('+ extra pay, - recovery');
            $table->string('reason', 150);
            $table->boolean('is_auto')->default(false)->comment('1 = made by the system after a change to a transferred month');
            $table->foreignId('payroll_employee_id')->nullable()->constrained('payroll_employees')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->index(['employee_id', 'apply_month']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('salary_adjustments');
    }
}
