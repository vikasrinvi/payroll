<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateProfessionalTaxSlabsTable extends Migration
{
    public function up()
    {
        FastSchema::create('professional_tax_slabs', function (Blueprint $table) {
            $table->id();
            $table->string('state', 5)->comment('State code (PayrollConstants::indianStates)');
            $table->unsignedTinyInteger('gender')->nullable()->comment('Only for this gender; empty = everyone else');
            $table->decimal('min_gross', 12, 2)->default(0)->comment('Earned gross from (inclusive)');
            $table->decimal('max_gross', 12, 2)->nullable()->comment('Earned gross up to (inclusive); empty = no upper limit');
            $table->decimal('monthly_amount', 10, 2)->default(0);
            $table->unsignedTinyInteger('special_month')->nullable()->comment('1-12: month with a different amount');
            $table->decimal('special_amount', 10, 2)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['state', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('professional_tax_slabs');
    }
}
