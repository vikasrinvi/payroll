<?php

namespace Tests\Feature;

use App\Models\User;
use App\Rules\FieldRule;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The shared field rules (config/field_rules.php) are enforced by the server and sent to the browser. */
class FieldRulesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    public function test_server_refuses_wrong_kind_of_text(): void
    {
        $this->post(route('employees.store'), [
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'RULE01', 'name' => 'Ramesh123', 'joining_date' => '2026-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'pan_number' => 'ABCDE12345',
        ])->assertSessionHasErrors([
            'name' => __('field_rules.person_name', ['attribute' => 'name']),
            'pan_number',
        ]);

        $this->post(route('departments.store'), ['code' => 'R1', 'name' => '12345', 'status' => 1])->assertSessionHasErrors('name');
        $this->post(route('leaves.types.store'), ['code' => 'E1', 'name' => 'Extra', 'is_paid' => 1, 'status' => 1])->assertSessionHasErrors('code');

        $this->post(route('employees.store'), [
            'employee_category_id' => $this->defaultCategoryId(), 'employee_code' => 'RULE02', 'name' => "Ramesh D'Souza", 'joining_date' => '2026-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'pan_number' => 'abcde1234f',
        ])->assertSessionHasNoErrors();
    }

    public function test_every_rule_reaches_the_browser_and_matches_the_server(): void
    {
        $html = $this->get(route('employees.index'))->assertOk()->getContent();
        $this->assertStringContainsString('window.PayrollFieldRules', $html);
        $this->assertStringContainsString('data-rule="person_name"', $html);
        $this->assertStringContainsString('form-validation.js', $html);

        $browser = FieldRule::forBrowser();
        $this->assertSame(array_keys(config('field_rules')), array_keys($browser));
        foreach ($browser as $name => $rule) {
            $this->assertNotSame('field_rules.' . $name, $rule['message'], "Message missing for {$name}");
        }
    }
}
