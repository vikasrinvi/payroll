<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEmployeesTable extends Migration
{
    public function up()
    {
        FastSchema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('employee_code', 40);
            $table->unsignedInteger('serial_no')->nullable();
            $table->string('name', 160);
            $table->string('father_name', 160)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->unsignedTinyInteger('gender')->nullable()->comment('PayrollConstants::GENDER_*');
            $table->string('aadhaar_number', 12)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('permanent_address', 500)->nullable();
            $table->string('present_line1', 150)->nullable();
            $table->string('present_line2', 150)->nullable();
            $table->string('present_city', 80)->nullable();
            $table->string('present_district', 80)->nullable();
            $table->string('present_state', 5)->nullable()->comment('State code (PayrollConstants::indianStates)');
            $table->string('present_pincode', 6)->nullable();
            $table->boolean('permanent_same_as_present')->default(false);
            $table->string('permanent_line1', 150)->nullable();
            $table->string('permanent_line2', 150)->nullable();
            $table->string('permanent_city', 80)->nullable();
            $table->string('permanent_district', 80)->nullable();
            $table->string('permanent_state', 5)->nullable()->comment('State code (PayrollConstants::indianStates)');
            $table->string('permanent_pincode', 6)->nullable();
            $table->string('email', 160)->nullable();
            $table->string('mobile', 15)->nullable();
            $table->date('joining_date');
            $table->string('designation', 120)->nullable();
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->foreignId('employee_category_id')->nullable()->constrained('employee_categories')->nullOnDelete();
            $table->boolean('is_dealer_employee')->default(false);
            $table->foreignId('reporting_to_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->unsignedTinyInteger('weekly_off_day')->nullable()->comment('0 = Sunday ... 6 = Saturday; null = company default');
            $table->string('uan_number', 12)->nullable();
            $table->string('pf_member_id', 30)->nullable();
            $table->string('pan_number', 20)->nullable();
            $table->string('esic_ip_number', 17)->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->string('bank_account_number', 20)->nullable();
            $table->string('bank_ifsc', 11)->nullable();
            $table->unsignedTinyInteger('payment_mode')->nullable()->comment('PayrollConstants::PAYMENT_*');
            $table->boolean('pf_applicable')->default(true);
            $table->foreignId('pf_rule_id')->nullable()->constrained('statutory_payroll_rules')->nullOnDelete();
            $table->boolean('esic_applicable')->default(true);
            $table->boolean('eps_applicable')->default(true);
            $table->string('work_state', 5)->nullable()->comment('Professional Tax state; empty = present address state');
            $table->boolean('pt_applicable')->default(true);
            $table->boolean('income_tax_applicable')->default(false);
            $table->unsignedTinyInteger('status')->default(1)->comment('1 = Active, 2 = Probation, 3 = On Notice, 4 = Separated');
            $table->date('probation_end_date')->nullable();
            $table->date('notice_date')->nullable();
            $table->date('separation_date')->nullable();
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['aadhaar_number', 'is_live'], 'employees_aadhaar_number_unique_live');
            $table->index(['company_id', 'status']);
            $table->unique(['email', 'is_live'], 'employees_email_unique_live');
            $table->unique(['employee_code', 'is_live'], 'employees_employee_code_unique_live');
            $table->index(['name']);
            $table->unique(['pf_member_id', 'is_live'], 'employees_pf_member_id_unique_live');
            $table->unique(['serial_no', 'is_live'], 'employees_serial_no_unique_live');
            $table->index(['status', 'joining_date'], 'employees_status_joining_index');
            $table->unique(['uan_number', 'is_live'], 'employees_uan_number_unique_live');
            $table->unique(['user_id', 'is_live'], 'employees_user_id_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('employees');
    }
}
