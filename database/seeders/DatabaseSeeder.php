<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        // Admin, roles, the base setup and the payroll masters. Demo data only on request:
        // php artisan db:seed --class=DemoDataSeeder
        // One transaction: MySQL syncs to disk once instead of after every insert.
        DB::transaction(function () {
            $this->call(RbacSeeder::class);
            $this->call(BaseSetupSeeder::class);
            $this->call(ReferenceDataSeeder::class);
            $this->call(SalaryHeadSeeder::class);
            $this->call(MastersSeeder::class);
        });
    }
}
