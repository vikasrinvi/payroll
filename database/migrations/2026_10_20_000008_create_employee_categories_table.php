<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEmployeeCategoriesTable extends Migration
{
    public function up()
    {
        FastSchema::create('employee_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 120);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['code', 'is_live'], 'employee_categories_code_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('employee_categories');
    }
}
