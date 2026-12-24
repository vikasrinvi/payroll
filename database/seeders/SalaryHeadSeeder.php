<?php

namespace Database\Seeders;

use App\Models\PayrollComponent;
use App\Models\SalaryHead;
use App\Models\SalaryTreatment;
use App\Support\PayrollConstants;
use Illuminate\Database\Seeder;

/**
 * The salary head master: name, Add / Deduct, sequence and "Show inside Other" of every head.
 * Built-in heads (Basic, DA, Other, Loan Amount, Less Other, Income Tax) come with the migration;
 * here they get their names and order, unless someone already changed them. Every other head is
 * added with its payroll rule (formula head_<code>), like Salary Master → Add Head does.
 * A head that already exists (also a removed one) is left as it is, so it is safe to run again.
 *
 *   php artisan db:seed --class=SalaryHeadSeeder
 */
class SalaryHeadSeeder extends Seeder
{
    /** code => [name, Add / Deduct, sequence, shown inside Other / Other Expense] */
    public const HEADS = [
        SalaryHead::BASIC => ['Basic', SalaryHead::ADD, 10, false],
        SalaryHead::DA => ['DA', SalaryHead::ADD, 20, false],
        'hra' => ['HRA', SalaryHead::ADD, 40, false],
        'conveyance' => ['Conveyance Allowance', SalaryHead::ADD, 50, false],
        'telephone_allowance' => ['Telephone Allowance', SalaryHead::ADD, 51, false],
        'cca' => ['CCA', SalaryHead::ADD, 54, true],
        'performance_allowance' => ['Performance Allowance', SalaryHead::ADD, 57, true],
        'special_allowance' => ['Special Allowance', SalaryHead::ADD, 60, false],
        'fuel_reimbursement' => ['Fuel Reimbursement', SalaryHead::ADD, 65, true],
        SalaryHead::OTHER => ['Other', SalaryHead::ADD, 90, true],
        SalaryHead::LOAN_AMOUNT => ['Loan Amount', SalaryHead::DEDUCT, 130, false],
        // The code stays "colony" (the old system's COLONY_RATE is imported into it).
        'colony' => ['House Rent', SalaryHead::DEDUCT, 132, false],
        'electricity_charges' => ['Electricity Charges', SalaryHead::DEDUCT, 134, false],
        SalaryHead::FIXED_TDS => ['Income Tax (TDS)', SalaryHead::DEDUCT, 137, false],
        SalaryHead::OTHER_EXPENSE => ['Less Other', SalaryHead::DEDUCT, 139, false],
    ];

    /** Names the migration gives the built-in heads: only these are renamed here. */
    private const BUILT_IN_NAMES = [
        SalaryHead::BASIC => 'Basic',
        SalaryHead::DA => 'DA',
        SalaryHead::OTHER => 'Other',
        SalaryHead::LOAN_AMOUNT => 'Loan Amount',
        SalaryHead::OTHER_EXPENSE => 'Other Expense',
        SalaryHead::FIXED_TDS => 'Fixed TDS',
    ];

    public function run()
    {
        $existing = SalaryHead::withTrashed()->get()->keyBy('code');
        $treatments = SalaryTreatment::pluck('id', 'code');
        $added = 0;

        foreach (self::HEADS as $code => [$name, $addDeduct, $sequence, $isOther]) {
            $head = $existing->get($code);
            if ($head) {
                // Built-in head still as the migration made it: give it its name and place.
                if ($head->is_system && $head->name === (self::BUILT_IN_NAMES[$code] ?? null)) {
                    $head->update(['name' => $name, 'sequence' => $sequence, 'is_other' => $isOther]);
                }
                continue;
            }

            $head = SalaryHead::create([
                'code' => $code, 'name' => $name, 'add_deduct' => $addDeduct, 'sequence' => $sequence,
                'is_other' => $isOther, 'is_system' => false, 'is_active' => true,
            ]);
            $isAdd = $head->isAdd();
            PayrollComponent::withTrashed()->firstOrCreate(['code' => $head->variable()], [
                'name' => $head->name,
                'component_type' => $isAdd ? PayrollConstants::COMPONENT_EARNING : PayrollConstants::COMPONENT_DEDUCTION,
                'salary_treatment_id' => $treatments[$isAdd ? PayrollConstants::TREATMENT_EARNING : PayrollConstants::TREATMENT_EMPLOYEE_DEDUCTION] ?? null,
                'calculation_type' => PayrollConstants::CALCULATION_FORMULA,
                'formula' => $head->variable(),
                'amount' => 0,
                'sequence' => $sequence,
                'is_active' => true,
            ]);
            $added++;
        }

        if ($this->command) {
            $this->command->info("Added $added salary heads (existing heads left as they are).");
        }
    }
}
