<?php

namespace Tests\Feature;

use App\Models\LeavePayRule;
use App\Models\StatutoryPayrollRule;
use App\Models\User;
use App\Models\WageBasis;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Statutory rule Status field, and which rules may not run on the same dates. */
class StatutoryRuleStatusTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    private function rule(array $data): array
    {
        return $data + ['rule_type' => 'pf', 'effective_from' => '2035-01-01', 'wage_basis_id' => WageBasis::where('code', 'basic_da')->value('id'),
            'wage_ceiling' => '15000', 'employee_rate' => '12%', 'employer_rate' => '12%', 'pension_rate' => '0', 'status' => '1'];
    }

    public function test_status_chosen_in_the_form_is_saved(): void
    {
        $this->postJson(route('payroll-rules.store'), $this->rule(['name' => 'Test Inactive Rule', 'status' => '0']), self::AJAX)->assertOk();
        $this->assertSame(0, StatutoryPayrollRule::where('name', 'Test Inactive Rule')->value('status'));
    }

    public function test_same_pf_type_on_the_same_dates_is_refused_but_other_types_run_side_by_side(): void
    {
        StatutoryPayrollRule::where('rule_type', 'pf')->update(['status' => 0]);
        $this->postJson(route('payroll-rules.store'), $this->rule(['name' => 'Test Ceiling A']), self::AJAX)->assertOk();
        $this->postJson(route('payroll-rules.store'), $this->rule(['name' => 'Test Ceiling B']), self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('effective_from');
        $this->postJson(route('payroll-rules.store'), $this->rule(['name' => 'Test Full Basic', 'wage_ceiling' => '']), self::AJAX)->assertOk();
        // A ceiling of 0 is no ceiling too: a full-wage PF type, not in the way of the ceiling rules.
        StatutoryPayrollRule::where('name', 'Test Full Basic')->update(['wage_ceiling' => 0]);
        $ceiling = StatutoryPayrollRule::where('name', 'Test Ceiling A')->firstOrFail();
        $this->putJson(route('payroll-rules.update', $ceiling), $this->rule(['name' => 'Test Ceiling A', 'effective_to' => '2036-09-16']), self::AJAX)->assertOk();
        $this->postJson(route('payroll-rules.store'), $this->rule(['name' => 'Test Full Basic 2', 'wage_ceiling' => '0']), self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('effective_from');

        $inactive = StatutoryPayrollRule::create($this->rule(['name' => 'Test Ceiling C', 'status' => 0, 'employee_rate' => 0.12, 'employer_rate' => 0.12, 'pension_rate' => 0, 'wage_ceiling' => 15000]));
        $this->putJson(route('payroll-rules.activate', $inactive), [], self::AJAX)->assertStatus(422);
    }

    public function test_leave_pay_rule_with_an_end_date_inside_an_open_rule_is_refused(): void
    {
        $open = LeavePayRule::whereNull('effective_to')->firstOrFail();
        $this->postJson(route('payroll-rules.leave-pay.store'), [
            'name' => 'Short rule', 'day_basis' => 25, 'wage_basis_id' => $open->wage_basis_id, 'effective_from' => '2035-01-01', 'effective_to' => '2035-03-31',
        ], self::AJAX)->assertStatus(422);
        $this->assertNull($open->fresh()->effective_to, 'The open rule is not cut short');
    }
}
