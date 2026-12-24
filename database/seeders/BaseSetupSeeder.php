<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Support\PayrollConstants;
use Illuminate\Database\Seeder;

/**
 * What an empty database needs before real data is imported: the company, the leave types
 * used in attendance (EL, CL, ML, Comp Off) and the company weekly off (Every Sunday).
 * Safe to run again: nothing is duplicated.
 */
class BaseSetupSeeder extends Seeder
{
    public function run()
    {
        $company = Company::firstOrCreate(['code' => 'DEFAULT'], [
            'name' => 'Baidyanath Payroll', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR', 'status' => PayrollConstants::STATUS_ACTIVE,
        ]);

        foreach ([['EL', 'Earned Leave', 15], ['CL', 'Casual Leave', 10], ['ML', 'Medical Leave', 15], ['CO', 'Compensatory Off', 0]] as [$code, $name, $quota]) {
            LeaveType::firstOrCreate(['code' => $code], [
                'company_id' => $company->id, 'name' => $name, 'is_paid' => true, 'annual_quota' => $quota, 'status' => PayrollConstants::STATUS_ACTIVE,
            ]);
        }

        if (! Holiday::where('type', 'weekly_off')->exists()) {
            Holiday::create([
                'company_id' => $company->id, 'holiday_date' => '1970-01-04', 'name' => 'Every Sunday',
                'type' => 'weekly_off', 'status' => PayrollConstants::STATUS_ACTIVE,
            ]);
        }
    }
}
