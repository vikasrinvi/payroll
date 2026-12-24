<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCompaniesTable extends Migration
{
    public function up()
    {
        FastSchema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('name', 180);
            $table->string('timezone', 60)->default('Asia/Kolkata');
            $table->char('currency', 3)->default('INR');
            $table->unsignedTinyInteger('status')->default(1)->comment('1 = Active, 0 = Inactive');
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['code', 'is_live'], 'companies_code_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('companies');
    }
}
