<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Department;
use App\Models\EmployeeCategory;
use App\Models\Grade;
use App\Support\PayrollConstants;
use Illuminate\Database\Seeder;

/**
 * Common departments, grades and employee categories, so the employee form has choices.
 * A code that already exists (also a removed one) is left as it is: nothing is duplicated
 * or overwritten, so it is safe to run again.
 *
 *   php artisan db:seed --class=MastersSeeder
 */
class MastersSeeder extends Seeder
{
    private const DEPARTMENTS = [
        'FMKT' => 'Field Staff',
        'OFF' => 'Office',
    ];

    private const GRADES = [
        'US' => 'Unskilled',
        'SS' => 'Semi-Skilled',
        'SK' => 'Skilled',
    ];

    private const EMPLOYEE_CATEGORIES = [
        'ASOC' => 'Associates',
        'FS' => 'Field Staff',
        'OP' => 'Office Staff',
    ];

    public function run()
    {
        $companyId = optional(Company::orderBy('id')->first())->id;
        if (! $companyId) {
            $this->command->error('No company yet: run BaseSetupSeeder first (php artisan db:seed --class=BaseSetupSeeder).');

            return;
        }

        $added = [
            'departments' => $this->add(Department::class, self::DEPARTMENTS, ['company_id' => $companyId]),
            'grades' => $this->add(Grade::class, self::GRADES),
            'employee categories' => $this->add(EmployeeCategory::class, self::EMPLOYEE_CATEGORIES),
        ];

        foreach ($added as $what => $count) {
            $this->command->info("Added $count $what (existing codes left as they are).");
        }
    }

    /** Adds every code not in the table yet; returns how many were added. */
    private function add(string $model, array $rows, array $extra = []): int
    {
        $existing = $model::withTrashed()->pluck('code')->map(function ($code) {
            return strtoupper($code);
        })->all();
        $added = 0;
        foreach ($rows as $code => $name) {
            if (in_array($code, $existing, true)) {
                continue;
            }
            $model::create($extra + ['code' => $code, 'name' => $name, 'status' => PayrollConstants::STATUS_ACTIVE]);
            $added++;
        }

        return $added;
    }
}
