<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSettingsTable extends Migration
{
    public function up()
    {
        FastSchema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120);
            $table->text('value')->nullable();
            $table->string('type', 40)->default('string');
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->unique(['key', 'is_live'], 'settings_key_unique_live');
        });
    }

    public function down()
    {
        Schema::dropIfExists('settings');
    }
}
