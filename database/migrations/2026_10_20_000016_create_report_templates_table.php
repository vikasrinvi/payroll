<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateReportTemplatesTable extends Migration
{
    public function up()
    {
        FastSchema::create('report_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('dataset', 60);
            $table->json('params');
            $table->boolean('shared')->default(true)->comment('Visible to everyone who can see reports');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->index(['shared', 'created_by']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('report_templates');
    }
}
