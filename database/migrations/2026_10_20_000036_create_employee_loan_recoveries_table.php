<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEmployeeLoanRecoveriesTable extends Migration
{
    public function up()
    {
        FastSchema::create('employee_loan_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained('employee_loans')->cascadeOnDelete();
            $table->foreignId('payroll_employee_id')->nullable()->constrained('payroll_employees')->nullOnDelete();
            $table->char('month', 7);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->unique(['employee_loan_id', 'month']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('employee_loan_recoveries');
    }
}
