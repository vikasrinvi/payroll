<?php

namespace Tests\Feature;

use App\Models\EmployeeCategory;
use App\Models\Grade;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Grade and Employee Category masters: code + name, picked on the employee. */
class LookupMasterTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    public function test_pages_open(): void
    {
        $this->get(route('grades.index'))->assertOk()->assertSee('data-server-table', false)->assertSee('data-page-help="grades"', false);
        $this->get(route('employee-categories.index'))->assertOk()->assertSee('data-page-help="employee_categories"', false);
    }

    public function test_grade_add_edit_and_inactive(): void
    {
        $this->postJson(route('grades.store'), ['name' => 'Test Skilled', 'code' => 'TSK9'], self::AJAX)->assertOk();
        $grade = Grade::where('code', 'TSK9')->firstOrFail();
        $this->assertSame(PayrollConstants::STATUS_ACTIVE, $grade->status);

        $this->postJson(route('grades.store'), ['name' => 'Other', 'code' => 'TSK9'], self::AJAX)->assertStatus(422)->assertJsonValidationErrors('code');

        $this->putJson(route('grades.update', $grade->id), ['name' => 'Test Semi Skilled', 'code' => 'TSK9', 'status' => 1], self::AJAX)->assertOk();
        $this->assertSame('Test Semi Skilled', $grade->fresh()->name);

        $this->deleteJson(route('grades.destroy', $grade->id), [], self::AJAX)->assertOk();
        $this->assertSame(PayrollConstants::STATUS_INACTIVE, $grade->fresh()->status);
        $this->assertSoftDeleted('grades', ['id' => $grade->id]);
        $this->assertArrayNotHasKey($grade->id, Grade::forSelect(), 'Not offered any more');
    }

    public function test_category_quick_add_from_employee_form(): void
    {
        $this->postJson(route('employee-categories.store'), ['name' => 'Test Operator', 'code' => 'TOP9', 'quick' => 1], self::AJAX)
            ->assertOk()
            ->assertJsonPath('option.text', 'Test Operator (TOP9)');
        $this->assertNotNull(EmployeeCategory::where('code', 'TOP9')->first());
        $this->get(route('employees.index'))->assertSee('data-quick-add="employee_category"', false)->assertSee('data-quick-add="grade"', false);
    }
}
