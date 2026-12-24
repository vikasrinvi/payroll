<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEmployeeLoansTable extends Migration
{
    public function up()
    {
        FastSchema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('loan_type', 20)->default('loan')->comment('loan or advance');
            $table->decimal('amount', 12, 2);
            $table->decimal('emi_amount', 12, 2)->comment('Recovered every salary month');
            $table->char('start_month', 7)->comment('Y-m: first salary month it is recovered from');
            $table->date('given_on')->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1 active, 2 paused, 3 closed');
            $table->string('remarks', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['employee_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('employee_loans');
    }
}
