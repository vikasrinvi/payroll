<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWageBasesTable extends Migration
{
    public function up()
    {
        FastSchema::create('wage_bases', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->json('parts')->comment('basic, da, other, head_<code>, gross or ctc');
            $table->unsignedTinyInteger('status')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['code', 'is_live'], 'wage_bases_code_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('wage_bases');
    }
}
