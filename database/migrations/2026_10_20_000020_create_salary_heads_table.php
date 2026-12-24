<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSalaryHeadsTable extends Migration
{
    public function up()
    {
        FastSchema::create('salary_heads', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->unsignedTinyInteger('add_deduct')->default(1)->comment('1 = Add, 2 = Deduct');
            $table->boolean('is_other')->default(false)->comment('Shown inside Other in reports, paysheet and payslip');
            $table->boolean('is_system')->default(false)->comment('Basic, DA… : cannot be deleted');
            $table->unsignedSmallInteger('sequence')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['code', 'is_live'], 'salary_heads_code_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('salary_heads');
    }
}
