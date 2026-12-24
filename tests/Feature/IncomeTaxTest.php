<?php

namespace Tests\Feature;

use App\Repositories\PayrollRunRepository;
use Tests\TestCase;

/** Monthly TDS under the new regime (FY 2025-26): slabs, 75k standard deduction, 87A rebate, 4% cess. */
class IncomeTaxTest extends TestCase
{
    private function monthlyTax(float $gross): float
    {
        $method = new \ReflectionMethod(PayrollRunRepository::class, 'monthlyTax');
        $method->setAccessible(true);

        return $method->invoke(app(PayrollRunRepository::class), $gross)['monthly_tax'];
    }

    public function test_no_tax_up_to_twelve_lakh_taxable(): void
    {
        // 12,00,000 - 75,000 = 11,25,000 taxable: fully rebated under 87A.
        $this->assertSame(0.0, (float) $this->monthlyTax(100000));
    }

    public function test_marginal_relief_just_above_twelve_lakh(): void
    {
        // 12,96,000 - 75,000 = 12,21,000. Slab tax 63,150 is capped at the 21,000 above 12 lakh, + 4% cess.
        $this->assertEqualsWithDelta(21000 * 1.04 / 12, $this->monthlyTax(108000), 0.01);
    }

    public function test_slab_tax_with_cess(): void
    {
        // 18,00,000 - 75,000 = 17,25,000: 20,000 + 40,000 + 60,000 + 25,000 = 1,45,000, + 4% cess.
        $this->assertEqualsWithDelta(145000 * 1.04 / 12, $this->monthlyTax(150000), 0.01);
    }
}
