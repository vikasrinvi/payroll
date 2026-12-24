<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePayrollComponentsTable extends Migration
{
    public function up()
    {
        FastSchema::create('payroll_components', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80);
            $table->string('name', 120);
            $table->string('component_type', 30);
            $table->string('pay_treatment', 40)->default('employee_deduction');
            $table->foreignId('salary_treatment_id')->nullable()->constrained('salary_treatments')->nullOnDelete();
            $table->string('calculation_type', 30)->default('formula');
            $table->text('formula')->nullable();
            $table->decimal('amount', 14, 2)->default(0);
            $table->unsignedInteger('sequence')->default(100);
            $table->boolean('is_active')->default(true);
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['code', 'is_live'], 'payroll_components_code_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('payroll_components');
    }
}
