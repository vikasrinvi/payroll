<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Category-wise Settings and Activity Log.
 * - category_settings: what a category user saves on Settings applies to their category's users only (on top
 *   of the company settings, which stay for everyone else).
 * - activity_logs.category_ids: the Employee Categories each entry is about (its employee, holiday, role,
 *   user…, and the category of the user who did it), so a category user sees only their category's entries.
 *   Existing entries are filled in from their subject and user.
 */
class CategorySettingsAndActivityCategories extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('category_settings')) {
            FastSchema::create('category_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_category_id');
                $table->string('key', 80);
                $table->text('value')->nullable();
                $table->timestamps();
                $table->unique(['employee_category_id', 'key']);
            });
        }

        if (! Schema::hasColumn('activity_logs', 'category_ids')) {
            Schema::table('activity_logs', function (Blueprint $table) {
                $table->json('category_ids')->nullable()->after('subject_label');
            });
            $users = [];
            DB::table('activity_logs')->select('id', 'subject_type', 'subject_id', 'user_id')->orderBy('id')
                ->chunkById(500, function ($rows) use (&$users) {
                    foreach ($rows as $row) {
                        if ($row->user_id && ! array_key_exists($row->user_id, $users)) {
                            $users[$row->user_id] = \App\Models\User::find($row->user_id);
                        }
                        $ids = \App\Support\ActivityLogger::categoryIdsFor($row->subject_type, $row->subject_id, $users[$row->user_id] ?? null);
                        if ($ids) {
                            DB::table('activity_logs')->where('id', $row->id)->update(['category_ids' => json_encode($ids)]);
                        }
                    }
                });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('activity_logs', 'category_ids')) {
            Schema::table('activity_logs', function (Blueprint $table) {
                $table->dropColumn('category_ids');
            });
        }
        Schema::dropIfExists('category_settings');
    }
}
