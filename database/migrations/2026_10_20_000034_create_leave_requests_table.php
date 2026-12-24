<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateLeaveRequestsTable extends Migration
{
    public function up()
    {
        FastSchema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('days', 8, 2)->default(0);
            $table->string('reason', 255)->nullable();
            $table->string('message_subject', 180)->nullable();
            $table->text('message_body')->nullable();
            $table->json('notify_user_ids')->nullable();
            $table->unsignedTinyInteger('status')->default(2)->comment('1 = Pending, 2 = Approved, 3 = Rejected');
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->index(['employee_id', 'start_date', 'end_date']);
            $table->index(['status', 'start_date', 'end_date'], 'leave_requests_status_dates_index');
        });
    }

    public function down()
    {
        Schema::dropIfExists('leave_requests');
    }
}
