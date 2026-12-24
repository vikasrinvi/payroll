<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sequence No. may have decimals (2.5 goes between 2 and 3) so an employee can be put between two others
 * without renumbering. Whole numbers already saved stay the same; the Sr. No. shown counts 1, 2, 3… as before.
 */
class AllowDecimalEmployeeSerialNo extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE employees MODIFY serial_no DECIMAL(8,2) UNSIGNED NULL');
    }

    public function down()
    {
        DB::statement('ALTER TABLE employees MODIFY serial_no INT UNSIGNED NULL');
    }
}
