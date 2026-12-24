<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A holiday can now be for several Employee Categories at once (not just one, or every category): the
 * one-to-one `employee_category_id` column moves to a `holiday_categories` pivot table. No row there =
 * every category, same meaning as before. Existing single-category holidays keep their one category.
 */
class AddMultiCategoryHolidays extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('holiday_categories')) {
            FastSchema::create('holiday_categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('holiday_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('employee_category_id');
                $table->index('employee_category_id');
                $table->unique(['holiday_id', 'employee_category_id']);
            });
        }

        if (Schema::hasColumn('holidays', 'employee_category_id')) {
            // Every existing single-category holiday becomes a one-row pivot; "all categories" stays as no row.
            DB::table('holidays')->whereNotNull('employee_category_id')->orderBy('id')->get(['id', 'employee_category_id'])
                ->each(function ($holiday) {
                    DB::table('holiday_categories')->insertOrIgnore([
                        'holiday_id' => $holiday->id,
                        'employee_category_id' => $holiday->employee_category_id,
                    ]);
                });

            // The company_id foreign key needs an index that starts with company_id before the unique key goes.
            if (! collect(DB::select("show index from holidays where Key_name = 'holidays_company_date_index'"))->count()) {
                Schema::table('holidays', function (Blueprint $table) {
                    $table->index(['company_id', 'holiday_date'], 'holidays_company_date_index');
                });
            }
            if (Schema::hasColumn('holidays', 'category_key')) {
                Schema::table('holidays', function (Blueprint $table) {
                    $table->dropUnique('holidays_company_date_category_unique_live');
                });
            }
            Schema::table('holidays', function (Blueprint $table) {
                $table->dropColumn(array_values(array_filter(['employee_category_id', 'category_key'], function ($column) {
                    return Schema::hasColumn('holidays', $column);
                })));
            });
            // Overlap between category sets (e.g. one Factory holiday and one HQ holiday on the same date)
            // is checked in the app (HolidayRequest / QuickHolidayRequest), not by a DB unique key.
        }
    }

    public function down()
    {
        if (! Schema::hasColumn('holidays', 'employee_category_id')) {
            Schema::table('holidays', function (Blueprint $table) {
                $table->unsignedBigInteger('employee_category_id')->nullable()->after('company_id')->index();
                $table->unsignedBigInteger('category_key')->storedAs('ifnull(`employee_category_id`,0)')->after('employee_category_id');
            });
            // A holiday with more than one category cannot fit back into one column: keep its lowest category id.
            DB::table('holiday_categories')->select('holiday_id', DB::raw('min(employee_category_id) as cat'))
                ->groupBy('holiday_id')->orderBy('holiday_id')->get()
                ->each(function ($row) {
                    DB::table('holidays')->where('id', $row->holiday_id)->update(['employee_category_id' => $row->cat]);
                });
            Schema::table('holidays', function (Blueprint $table) {
                $table->unique(['company_id', 'holiday_date', 'category_key', 'is_live'], 'holidays_company_date_category_unique_live');
            });
        }
        Schema::dropIfExists('holiday_categories');
    }
}
