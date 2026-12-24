<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateFinalSettlementsTable extends Migration
{
    public function up()
    {
        FastSchema::create('final_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->date('separation_date');
            $table->decimal('monthly_gross', 12, 2)->default(0)->comment('Last drawn monthly gross');
            $table->decimal('monthly_basic_da', 12, 2)->default(0)->comment('Last drawn monthly Basic + DA');
            $table->decimal('leave_days', 6, 2)->default(0)->comment('Leave days encashed');
            $table->decimal('leave_encashment', 12, 2)->default(0);
            $table->decimal('service_years', 6, 2)->default(0)->comment('Service in years (for display)');
            $table->unsignedTinyInteger('gratuity_years')->default(0)->comment('Years gratuity is paid for');
            $table->decimal('gratuity', 12, 2)->default(0);
            $table->unsignedSmallInteger('notice_days_required')->default(0);
            $table->unsignedSmallInteger('notice_days_served')->default(0);
            $table->decimal('notice_recovery', 12, 2)->default(0);
            $table->decimal('loan_recovery', 12, 2)->default(0);
            $table->decimal('other_earnings', 12, 2)->default(0);
            $table->string('other_earnings_note', 255)->nullable();
            $table->decimal('other_deductions', 12, 2)->default(0);
            $table->string('other_deductions_note', 255)->nullable();
            $table->decimal('net_payable', 12, 2)->default(0)->comment('Negative = the employee owes the company');
            $table->json('meta')->nullable()->comment('How each figure was worked out');
            $table->unsignedTinyInteger('status')->default(1)->comment('1 draft, 2 settled');
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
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
        Schema::dropIfExists('final_settlements');
    }
}
