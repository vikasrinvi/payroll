<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Salary Register → Quick Arrears & Deductions: many salaries' arrears / extra deductions in one sheet. */
class QuickAdjustmentTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 8, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function salary(string $code): PayrollEmployee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => "Adjust $code",
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000, 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();

        return PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
    }

    public function test_arrears_and_deductions_of_many_salaries_are_saved_together(): void
    {
        $one = $this->salary('QAJ1');
        $two = $this->salary('QAJ2');

        $page = $this->get(route('payroll.quick-adjust', ['month' => '2025-07']), self::AJAX)->assertOk()->getContent();
        $this->assertStringContainsString('data-qa2-row="' . $one->id . '"', $page);
        $this->assertStringContainsString(route('payroll.quick-adjust', ['month' => '2025-07']), $this->get(route('payroll.index', ['month' => '2025-07']))->getContent(), 'Button on the Salary Register');

        $rows = [
            $one->id => ['extra_earning' => '1500', 'extra_earning_note' => 'Arrears Apr–Jun', 'extra_deduction' => '', 'extra_deduction_note' => ''],
            $two->id => ['extra_earning' => '', 'extra_earning_note' => '', 'extra_deduction' => '200.4', 'extra_deduction_note' => 'Canteen'],
        ];
        $this->postJson(route('payroll.quick-adjust.save'), ['month' => '2025-07', 'rows_json' => json_encode($rows)], self::AJAX)
            ->assertOk()->assertJsonPath('message', __('messages.payroll.quick_adjust_saved', ['count' => 2]));
        $this->assertEquals(32500.0, (float) $one->fresh()->net_pay);
        $this->assertEquals(30800.0, (float) $two->fresh()->net_pay, 'Extra deduction in whole rupees');
        $this->assertSame('Arrears Apr–Jun', $one->fresh()->items->first(function ($item) {
            return ! empty($item->meta['manual']);
        })->meta['note']);

        // Emptied again: the amount comes off.
        $this->postJson(route('payroll.quick-adjust.save'), ['month' => '2025-07', 'rows_json' => json_encode([$one->id => ['extra_earning' => '', 'extra_earning_note' => '', 'extra_deduction' => '', 'extra_deduction_note' => '']])], self::AJAX)->assertOk();
        $this->assertEquals(31000.0, (float) $one->fresh()->net_pay);

        // Wrong or transferred rows: nothing saved, named.
        $this->postJson(route('payroll.quick-adjust.save'), ['month' => '2025-07', 'rows_json' => json_encode([$two->id => ['extra_earning' => '-5']])], self::AJAX)->assertStatus(422);
        $this->put(route('payroll.employees.settle', $one))->assertSessionHasNoErrors();
        $response = $this->postJson(route('payroll.quick-adjust.save'), ['month' => '2025-07', 'rows_json' => json_encode([$one->id => ['extra_earning' => '10']])], self::AJAX)->assertStatus(422);
        $this->assertStringContainsString('Adjust QAJ1', json_encode($response->json('errors')));
        $this->assertEquals(30800.0, (float) $two->fresh()->net_pay);
    }

    public function test_pf_is_cut_on_basic_da_and_arrears(): void
    {
        $basicDa = \App\Models\WageBasis::where('code', 'basic_da')->value('id');
        \App\Models\StatutoryPayrollRule::where('rule_type', 'pf')->update(['status' => 0]);
        $rule = \App\Models\StatutoryPayrollRule::create(['rule_type' => 'pf', 'name' => 'Test PF 15000', 'effective_from' => '2000-01-01',
            'wage_basis' => 'basic_da', 'wage_basis_id' => $basicDa, 'wage_ceiling' => 15000, 'employee_rate' => 0.12, 'employer_rate' => 0.12, 'pension_rate' => 0, 'status' => 1]);
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'QAPF', 'name' => 'Adjust QAPF',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'pf_rule_id' => $rule->id]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 8000, 'da_monthly' => 2000, 'other_monthly' => 5000,
            'pf_applicable' => true, 'pf_rule_id' => $rule->id, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $pf = function () use ($row) {
            return $row->fresh('items')->items->firstWhere('component_name', 'Employee PF');
        };
        // Basic + DA = 10,000 (Other is not PF wage): PF 1,200.
        $this->assertEquals(1200.0, (float) $pf()->amount);

        // Arrears 3,000: PF wage 13,000, PF 1,560; net = 18,000 - 1,560.
        $this->postJson(route('payroll.quick-adjust.save'), ['month' => '2025-07', 'rows_json' => json_encode([$row->id => ['extra_earning' => '3000', 'extra_earning_note' => 'Arrears']])], self::AJAX)->assertOk();
        $this->assertEquals(13000.0, (float) $pf()->meta['pf_wage']);
        $this->assertEquals(1560.0, (float) $pf()->amount);
        $this->assertEquals(16440.0, (float) $row->fresh()->net_pay);

        // Above the ceiling only 15,000 counts; the arrears stay after a recalculation.
        $this->postJson(route('payroll.quick-adjust.save'), ['month' => '2025-07', 'rows_json' => json_encode([$row->id => ['extra_earning' => '9000', 'extra_earning_note' => 'Arrears']])], self::AJAX)->assertOk();
        app(\App\Repositories\PayrollRunRepository::class)->recalculateEmployee($row);
        $this->assertEquals(1800.0, (float) $pf()->amount);
        $this->assertEquals(9000.0, (float) $row->fresh('items')->items->first(function ($item) {
            return ! empty($item->meta['manual']);
        })->amount);

        // Paysheet: Arrears comes right after Basic and DA, before Other Allow.
        $earn = array_keys(app(\App\Repositories\PaysheetRepository::class)->forRun($row->run)['sheet']->firstWhere('employee.id', $employee->id)['earn']);
        $this->assertSame(['Basic', 'DA', 'Arrears', 'Other'], $earn);
    }

    public function test_quick_adjust_has_its_own_permissions(): void
    {
        $role = \App\Models\Role::create(['code' => 'qadj_view_only', 'name' => 'Quick adjust view only']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('code', ['dashboard.view', 'payroll.view', 'quick_adjust.view'])->pluck('id'));
        $user = User::create(['name' => 'Adjust Viewer', 'email' => 'qadj.viewer@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->actingAs($user);

        $page = $this->get(route('payroll.quick-adjust', ['month' => '2025-07']), self::AJAX)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-qa2-save', $page, 'No Save without manage');
        $this->postJson(route('payroll.quick-adjust.save'), ['month' => '2025-07', 'rows_json' => '{}'], self::AJAX)->assertForbidden();
    }
}
