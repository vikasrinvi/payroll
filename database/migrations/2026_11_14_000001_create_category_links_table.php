<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which Employee Categories a salary head or a formula rule is for (App\Models\Concerns\HasEmployeeCategories).
 * No row = every category, as all of them were until now: nothing changes for existing heads and rules.
 */
class CreateCategoryLinksTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('category_links')) {
            return;
        }
        FastSchema::create('category_links', function (Blueprint $table) {
            $table->id();
            $table->string('linkable_type', 120);
            $table->unsignedBigInteger('linkable_id');
            $table->unsignedBigInteger('employee_category_id');
            $table->unique(['linkable_type', 'linkable_id', 'employee_category_id'], 'category_links_unique');
            $table->index('employee_category_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('category_links');
    }
}
