<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** created_by / updated_by / deleted_by hold the user id, rows are soft deleted, the screen shows names. */
class AuditTrailTest extends TestCase
{
    use DatabaseTransactions;

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
        $this->actingAs($this->admin);
    }

    private function department(): Department
    {
        $this->post(route('departments.store'), ['code' => 'AUD', 'name' => 'Audit Dept', 'status' => PayrollConstants::STATUS_ACTIVE])
            ->assertSessionHasNoErrors();

        return Department::where('code', 'AUD')->firstOrFail();
    }

    public function test_who_added_and_changed_is_saved_as_user_id(): void
    {
        $department = $this->department();
        $this->assertSame($this->admin->id, (int) $department->created_by);
        $this->assertSame($this->admin->id, (int) $department->updated_by);

        $other = User::create(['name' => 'Second Clerk', 'email' => 'second.clerk@example.test', 'password' => bcrypt('secret-123')]);
        // An Internal role: shared masters such as departments are changed by Internal users only.
        $other->roles()->sync([\App\Models\Role::where('code', 'hr_admin')->value('id')]);
        $this->actingAs($other);
        $department->update(['name' => 'Audit Department']);

        $department->refresh();
        $this->assertSame($this->admin->id, (int) $department->created_by, 'Creator never changes');
        $this->assertSame($other->id, (int) $department->updated_by);
        $this->assertSame('Second Clerk', $department->auditName('updater'));
    }

    public function test_delete_keeps_the_row_and_the_code_can_be_used_again(): void
    {
        $department = $this->department();
        $department->delete();

        $this->assertNull(Department::where('code', 'AUD')->first(), 'Hidden everywhere');
        $trashed = Department::withTrashed()->where('code', 'AUD')->firstOrFail();
        $this->assertNotNull($trashed->deleted_at);
        $this->assertSame($this->admin->id, (int) $trashed->deleted_by);

        // Unique check ignores the deleted row, and the database allows the same code again.
        $this->post(route('departments.store'), ['code' => 'AUD', 'name' => 'Audit Again', 'status' => PayrollConstants::STATUS_ACTIVE])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Department::withTrashed()->where('code', 'AUD')->count());

        // Two live rows with one code are still refused.
        $this->post(route('departments.store'), ['code' => 'AUD', 'name' => 'Audit Third', 'status' => PayrollConstants::STATUS_ACTIVE])
            ->assertSessionHasErrors('code');
    }

    public function test_changes_without_a_user_show_nothing(): void
    {
        auth()->logout();
        $department = Department::create(['company_id' => optional(Department::first())->company_id, 'code' => 'SYS', 'name' => 'Made by import', 'status' => 1]);

        $this->assertNull($department->created_by);
        $this->assertSame('', $department->auditName('creator'));
        $cell = view('shared.audit-cell', ['record' => $department->fresh()])->render();
        $this->assertStringNotContainsString('Added', $cell, 'Import / automatic: the cell stays empty');
    }

    public function test_lists_show_the_name_not_the_id(): void
    {
        $this->department();
        $response = $this->get(route('tables.rows', ['table' => 'departments', 'search' => 'AUD']))->assertOk();
        $html = $response->json('html') ?? $response->getContent();

        $this->assertStringContainsString($this->admin->name, $html);
        $this->assertStringContainsString('Added', $html);
    }
}
