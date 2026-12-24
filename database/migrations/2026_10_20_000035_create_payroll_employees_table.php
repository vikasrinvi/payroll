<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePayrollEmployeesTable extends Migration
{
    public function up()
    {
        FastSchema::create('payroll_employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->json('rates_snapshot')->nullable()->comment('Monthly rates of the month: head code => amount');
            $table->boolean('pf_applicable_snapshot')->default(true);
            $table->boolean('esic_applicable_snapshot')->default(true);
            $table->boolean('income_tax_applicable_snapshot')->default(false);
            $table->decimal('absent_days', 6, 2)->nullable();
            $table->decimal('paid_leave_days', 6, 2)->nullable();
            $table->decimal('lop_days', 6, 2)->nullable();
            $table->decimal('payable_days', 6, 2)->nullable();
            $table->decimal('working_days', 6, 2)->nullable();
            $table->decimal('gross_pay', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('net_pay', 14, 2)->default(0);
            $table->decimal('round_off', 8, 2)->default(0);
            $table->unsignedTinyInteger('status')->default(2)->comment('1 = Draft, 2 = Calculated, 3 = Paid');
            $table->timestamp('settled_at')->nullable();
            $table->json('payslip_snapshot')->nullable()->comment('Payslip as it was when transferred; never changes after');
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['payroll_run_id', 'employee_id', 'is_live'], 'payroll_employees_payroll_run_id_employee_id_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('payroll_employees');
    }
}
