<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Long work runs in the background: Laravel's queue table (jobs) and one row per piece of work
 * (background_tasks) that the screens follow — started, its progress, done or failed, and the file it made.
 */
class CreateJobsAndBackgroundTasks extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (! Schema::hasTable('background_tasks')) {
            Schema::create('background_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('type', 60)->comment('payroll_calculate, payroll_release_all, payslips_pdf, paysheet_pdf…');
                $table->string('label', 200);
                $table->unsignedTinyInteger('status')->default(1)->comment('1 = Queued, 2 = Running, 3 = Done, 4 = Failed');
                $table->unsignedTinyInteger('progress')->default(0)->comment('0 to 100');
                $table->text('message')->nullable()->comment('What it did, or why it failed');
                $table->json('payload')->nullable()->comment('What to do (month, ids, options…)');
                $table->string('file_path', 500)->nullable()->comment('File it made, under storage/app');
                $table->string('file_name', 200)->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('background_tasks');
        Schema::dropIfExists('jobs');
    }
}
