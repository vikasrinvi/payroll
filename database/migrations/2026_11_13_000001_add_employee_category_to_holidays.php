<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A holiday is for one Employee Category (Factory, Field Staff…) or for every category (no category).
 * Existing holidays stay for every category. One holiday per date and category: two categories may each
 * have their own holiday on the same date.
 */
class AddEmployeeCategoryToHolidays extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('holidays', 'employee_category_id')) {
            return;
        }
        Schema::table('holidays', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_category_id')->nullable()->after('company_id')->index();
            // 0 = every category: a unique index treats NULLs as different, so the key needs a value.
            $table->unsignedBigInteger('category_key')->storedAs('ifnull(`employee_category_id`,0)')->after('employee_category_id');
        });
        Schema::table('holidays', function (Blueprint $table) {
            $table->unique(['company_id', 'holiday_date', 'category_key', 'is_live'], 'holidays_company_date_category_unique_live');
        });
        DB::statement('ALTER TABLE holidays DROP INDEX holidays_company_id_holiday_date_unique_live');
    }

    public function down()
    {
        if (! Schema::hasColumn('holidays', 'employee_category_id')) {
            return;
        }
        // Category holidays on a date that already has another holiday cannot fit the old index.
        DB::table('holidays')->whereNotNull('employee_category_id')->whereNull('deleted_at')
            ->whereExists(function ($other) {
                $other->select(DB::raw(1))->from('holidays as h2')
                    ->whereColumn('h2.company_id', 'holidays.company_id')
                    ->whereColumn('h2.holiday_date', 'holidays.holiday_date')
                    ->whereColumn('h2.id', '<', 'holidays.id')
                    ->whereNull('h2.deleted_at');
            })
            ->update(['deleted_at' => now()]);
        Schema::table('holidays', function (Blueprint $table) {
            $table->unique(['company_id', 'holiday_date', 'is_live'], 'holidays_company_id_holiday_date_unique_live');
        });
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropUnique('holidays_company_date_category_unique_live');
            $table->dropIndex(['employee_category_id']);
            $table->dropColumn(['category_key', 'employee_category_id']);
        });
    }
}
