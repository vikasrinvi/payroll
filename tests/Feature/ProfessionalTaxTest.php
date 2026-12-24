<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\ProfessionalTaxSlab;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Professional Tax: the work state's slab for the earned gross, with a different amount in one month. */
class ProfessionalTaxTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 8, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());

        // Karnataka-style slabs (not seeded), from before the test months.
        ProfessionalTaxSlab::where('state', 'KA')->forceDelete();
        foreach ([[null, 0, 25000, 0, null, null], [null, 25000.01, null, 200, 2, 300], [PayrollConstants::GENDER_FEMALE, 0, null, 0, null, null]] as [$gender, $min, $max, $amount, $month, $special]) {
            ProfessionalTaxSlab::create(['state' => 'KA', 'gender' => $gender, 'min_gross' => $min, 'max_gross' => $max, 'monthly_amount' => $amount,
                'special_month' => $month, 'special_amount' => $special, 'effective_from' => '2025-01-01', 'status' => PayrollConstants::STATUS_ACTIVE]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(string $code, float $gross, array $attributes = []): Employee
    {
        $employee = Employee::create($attributes + ['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => 'Pt ' . $code,
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'gender' => PayrollConstants::GENDER_MALE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => $gross, 'basic_monthly' => $gross,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);

        return $employee;
    }

    private function pt(Employee $employee, string $month): ?float
    {
        $this->markAttendance($month);
        $this->post(route('payroll.calculate'), ['period_month' => $month])->assertSessionHasNoErrors();
        $item = PayrollEmployee::with('items')->where('employee_id', $employee->id)->whereHas('run.period', function ($query) use ($month) {
            $query->where('period_key', $month);
        })->firstOrFail()->items->firstWhere('component_name', 'Professional Tax');

        return $item ? (float) $item->amount : null;
    }

    public function test_slab_amount_and_special_month(): void
    {
        $employee = $this->employee('PTA1', 30000, ['work_state' => 'KA']);

        $this->assertSame(200.0, $this->pt($employee, '2025-07'));
        $this->assertSame(300.0, $this->pt($employee, '2025-02'));
    }

    public function test_below_the_slab_and_state_without_slabs_have_no_pt(): void
    {
        $low = $this->employee('PTB1', 20000, ['work_state' => 'KA']);
        $up = $this->employee('PTB2', 90000, ['work_state' => 'UP']);

        $exempt = $this->employee('PTB3', 90000, ['work_state' => 'KA', 'pt_applicable' => false]);

        $this->assertNull($this->pt($low, '2025-07'));
        $this->assertNull($this->pt($exempt, '2025-07'));
        $this->assertNull($this->pt($up, '2025-07'));
    }

    public function test_present_address_state_when_no_work_state(): void
    {
        $employee = $this->employee('PTC1', 30000, ['present_state' => 'KA']);

        $this->assertSame(200.0, $this->pt($employee, '2025-07'));
        $item = PayrollEmployee::with('items')->where('employee_id', $employee->id)->firstOrFail()->items->firstWhere('component_name', 'Professional Tax');
        $this->assertSame('KA', $item->meta['state']);
        $this->assertArrayNotHasKey('regime', $item->meta);
    }

    public function test_gender_slabs_apply_to_that_gender_only(): void
    {
        $woman = $this->employee('PTD1', 30000, ['work_state' => 'KA', 'gender' => PayrollConstants::GENDER_FEMALE]);

        $this->assertNull($this->pt($woman, '2025-07'));
    }

    public function test_pt_is_on_earned_gross(): void
    {
        // 26,000 a month, 4 days absent in a 31-day July: earned 22,645 is below the 25,000 slab.
        $employee = $this->employee('PTE1', 26000, ['work_state' => 'KA']);
        foreach (['2025-07-08', '2025-07-09', '2025-07-10', '2025-07-11'] as $date) {
            \App\Models\AttendanceEntry::create(['employee_id' => $employee->id, 'attendance_date' => $date, 'status' => PayrollConstants::ATTENDANCE_ABSENT]);
        }

        $this->assertNull($this->pt($employee, '2025-07'));
    }

    public function test_slab_master_saves_and_rejects_overlaps(): void
    {
        $this->get(route('payroll-rules.index'))->assertOk()->assertSee('Professional Tax')->assertSee('Karnataka');
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);

        $this->postJson(route('payroll-rules.professional-tax.store'), [
            'state' => 'KA', 'min_gross' => 30000, 'monthly_amount' => 250, 'effective_from' => '2025-01-01',
        ])->assertStatus(422)->assertJsonValidationErrors('min_gross');

        $this->postJson(route('payroll-rules.professional-tax.store'), [
            'state' => 'GJ', 'min_gross' => 12000.01, 'monthly_amount' => 200, 'effective_from' => '2025-01-01',
        ])->assertOk();
        $this->assertDatabaseHas('professional_tax_slabs', ['state' => 'GJ', 'monthly_amount' => 200, 'max_gross' => null]);

        $this->postJson(route('payroll-rules.professional-tax.store'), [
            'state' => 'GJ', 'min_gross' => 5000, 'max_gross' => 4000, 'monthly_amount' => 0, 'effective_from' => '2025-01-01',
        ])->assertStatus(422)->assertJsonValidationErrors('max_gross');
    }
}
