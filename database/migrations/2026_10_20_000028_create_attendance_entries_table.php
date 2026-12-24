<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAttendanceEntriesTable extends Migration
{
    public function up()
    {
        FastSchema::create('attendance_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->unsignedTinyInteger('status')->default(1)->comment('1 = Present, 2 = Absent, 3 = Leave, 4 = Weekly Off, 5 = Holiday');
            $table->foreignId('leave_type_id')->nullable()->constrained('leave_types')->nullOnDelete();
            $table->string('leave_day_part', 30)->nullable();
            $table->time('in_time')->nullable();
            $table->time('out_time')->nullable();
            $table->decimal('work_hours', 5, 2)->default(0);
            $table->string('remarks', 255)->nullable();
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->boolean('is_live')->nullable()->storedAs('if((`deleted_at` is null),1,NULL)');
            $table->index(['attendance_date', 'status'], 'attendance_date_status_index');
            $table->unique(['employee_id', 'attendance_date', 'is_live'], 'attendance_entries_employee_id_attendance_date_unique_live');
            $table->index(['employee_id', 'leave_type_id', 'status'], 'attendance_leave_usage_index');
        });
    }

    public function down()
    {
        Schema::dropIfExists('attendance_entries');
    }
}
