<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSalaryTreatmentsTable extends Migration
{
    public function up()
    {
        FastSchema::create('salary_treatments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('effect', 30)->comment('earning, employee_deduction, ctc_deduction or company_cost_only');
            $table->unsignedTinyInteger('status')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['code', 'is_live'], 'salary_treatments_code_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('salary_treatments');
    }
}
