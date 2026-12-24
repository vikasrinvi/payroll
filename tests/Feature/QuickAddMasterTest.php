<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Designation;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** "+" next to Department / Designation in the employee form: add one without leaving that form. */
class QuickAddMasterTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    private function ajax(): array
    {
        return ['X-Requested-With' => 'XMLHttpRequest'];
    }

    public function test_employee_form_has_plus_buttons_and_small_forms(): void
    {
        $html = $this->get(route('employees.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-quick-add="department"', $html);
        $this->assertStringContainsString('data-quick-add="designation"', $html);
        $this->assertStringContainsString('data-quick-add-modal="department"', $html);
        $this->assertStringContainsString('data-quick-add-modal="designation"', $html);
    }

    public function test_quick_department_returns_the_new_option(): void
    {
        $this->postJson(route('departments.store'), [
            'code' => 'QADD', 'name' => 'Quick Added Dept', 'status' => PayrollConstants::STATUS_ACTIVE, 'quick' => 1,
        ], $this->ajax())
            ->assertOk()
            ->assertJsonPath('option.text', 'Quick Added Dept')
            ->assertJsonPath('option.value', (string) Department::where('code', 'QADD')->value('id'));
    }

    public function test_quick_designation_returns_its_title_as_value(): void
    {
        $this->postJson(route('designations.store'), [
            'code' => 'QDES', 'title' => 'Quick Officer', 'status' => PayrollConstants::STATUS_ACTIVE, 'quick' => 1,
        ], $this->ajax())
            ->assertOk()
            ->assertJsonPath('option', ['value' => 'Quick Officer', 'text' => 'Quick Officer']);

        $this->assertTrue(Designation::where('title', 'Quick Officer')->exists());
    }

    public function test_quick_add_shows_validation_errors(): void
    {
        $this->postJson(route('departments.store'), ['quick' => 1, 'status' => PayrollConstants::STATUS_ACTIVE], $this->ajax())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }
}
