<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateStatutoryPayrollRulesTable extends Migration
{
    public function up()
    {
        FastSchema::create('statutory_payroll_rules', function (Blueprint $table) {
            $table->id();
            $table->string('rule_type', 30);
            $table->string('name', 255);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('wage_basis', 30)->default('gross');
            $table->foreignId('wage_basis_id')->nullable()->constrained('wage_bases')->nullOnDelete();
            $table->decimal('wage_ceiling', 12, 2)->nullable();
            $table->decimal('employee_rate', 10, 6)->default(0);
            $table->decimal('employer_rate', 10, 6)->default(0);
            $table->decimal('pension_rate', 10, 6)->default(0);
            $table->unsignedTinyInteger('status')->default(1)->comment('1 = Active, 0 = Inactive');
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->index(['rule_type', 'effective_from', 'effective_to', 'status'], 'statutory_rules_lookup_index');
        });
    }

    public function down()
    {
        Schema::dropIfExists('statutory_payroll_rules');
    }
}
