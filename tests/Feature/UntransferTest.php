<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Untransfer: once, after the user's own password; nothing else changes and it is logged. */
class UntransferTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 8, 5, 10));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    private function transferredSalary(): PayrollEmployee
    {
        $this->actingAs($this->admin());
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'UNT1', 'name' => 'Untransfer Person',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $this->defaultCategoryId()]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();
        $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();

        return $row->fresh();
    }

    public function test_untransfer_needs_the_password_happens_once_and_changes_nothing_else(): void
    {
        $row = $this->transferredSalary();
        $before = ['net' => (string) $row->net_pay, 'gross' => (string) $row->gross_pay, 'items' => $row->items()->orderBy('id')->get(['component_name', 'amount'])->toArray(), 'payslip' => $row->payslip_snapshot];

        // The register offers it on a transferred row.
        $this->get(route('payroll.index', ['month' => '2025-07']), self::AJAX)->assertSee(route('payroll.employees.untransfer.verify', $row), false);

        // Without the check, or with a wrong password: refused (and the wrong try is logged).
        $denied = ActivityLog::where('action', 'untransfer_denied')->count();
        $untransferred = ActivityLog::where('action', 'untransferred')->count();
        $this->putJson(route('payroll.employees.untransfer', $row), [], self::AJAX)->assertStatus(422);
        $this->postJson(route('payroll.employees.untransfer.verify', $row), ['email' => $this->admin()->email, 'password' => 'wrong-one'], self::AJAX)->assertStatus(422);
        $this->assertSame($denied + 1, ActivityLog::where('action', 'untransfer_denied')->count());
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $row->fresh()->status);

        // Right email + password, then the untransfer (after the confirm popup on the page).
        $this->postJson(route('payroll.employees.untransfer.verify', $row), ['email' => strtoupper($this->admin()->email), 'password' => 'password'], self::AJAX)->assertOk();
        $this->putJson(route('payroll.employees.untransfer', $row), [], self::AJAX)->assertOk()
            ->assertJsonPath('message', __('messages.payroll.untransferred_one', ['name' => 'Untransfer Person']));
        $row = $row->fresh();
        $this->assertNotSame(PayrollConstants::PAYROLL_PAID, $row->status);
        $this->assertTrue($row->isUntransferred());
        $this->assertSame($this->admin()->id, (int) $row->untransferred_by);
        $this->assertSame($untransferred + 1, ActivityLog::where('action', 'untransferred')->count());
        // Nothing else moved: amounts, lines and the payslip copy are as paid.
        $this->assertSame($before['net'], (string) $row->net_pay);
        $this->assertSame($before['gross'], (string) $row->gross_pay);
        $this->assertSame($before['items'], $row->items()->orderBy('id')->get(['component_name', 'amount'])->toArray());
        $this->assertSame($before['payslip'], $row->payslip_snapshot);

        // Not recalculated by anything: an absent day now, a month refresh, a manual Recalculate / Adjust.
        AttendanceEntry::where('employee_id', $row->employee_id)->where('attendance_date', '2025-07-14')->update(['status' => PayrollConstants::ATTENDANCE_ABSENT]);
        app(\App\Repositories\PayrollRunRepository::class)->calculateDraft('2025-07', true);
        $this->assertSame($before['net'], (string) $row->fresh()->net_pay);
        $this->putJson(route('payroll.employees.recalculate', $row), [], self::AJAX)->assertStatus(422);
        $this->postJson(route('payroll.quick-adjust.save'), ['month' => '2025-07', 'rows_json' => json_encode([$row->id => ['extra_earning' => '10']])], self::AJAX)->assertStatus(422);

        // Transferred again with the same amounts; a second untransfer is refused even with the password.
        $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $row->fresh()->status);
        $this->assertSame($before['net'], (string) $row->fresh()->net_pay);
        $this->assertSame($before['payslip'], $row->fresh()->payslip_snapshot);
        $this->postJson(route('payroll.employees.untransfer.verify', $row), ['email' => $this->admin()->email, 'password' => 'password'], self::AJAX)->assertOk();
        $this->putJson(route('payroll.employees.untransfer', $row), [], self::AJAX)->assertStatus(422)
            ->assertJsonFragment([__('messages.payroll.untransfer_once', ['name' => 'Untransfer Person'])]);
        $this->assertStringNotContainsString(route('payroll.employees.untransfer.verify', $row),
            $this->get(route('payroll.index', ['month' => '2025-07']), self::AJAX)->getContent(), 'No button the second time');
    }

    public function test_untransfer_all_takes_back_every_transferred_salary_of_the_month_once(): void
    {
        $first = $this->transferredSalary();
        $second = Employee::create(['company_id' => $first->employee->company_id, 'employee_code' => 'UNT2', 'name' => 'Second Person',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $this->defaultCategoryId()]);
        $this->addSalary(['employee_id' => $second->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->markAttendance('2025-07', $second);
        $this->postJson(route('payroll.employees.generate', $second), ['period_month' => '2025-07'], self::AJAX)->assertOk();
        $secondRow = PayrollEmployee::where('employee_id', $second->id)->firstOrFail();
        $this->put(route('payroll.employees.settle', $secondRow))->assertSessionHasNoErrors();
        // The first one was untransferred once before (and transferred again): it is left as it is.
        $this->postJson(route('payroll.employees.untransfer.verify', $first), ['email' => $this->admin()->email, 'password' => 'password'], self::AJAX)->assertOk();
        $this->putJson(route('payroll.employees.untransfer', $first), [], self::AJAX)->assertOk();
        $this->put(route('payroll.employees.settle', $first))->assertSessionHasNoErrors();
        $secondNet = (string) $secondRow->fresh()->net_pay;

        $page = $this->get(route('payroll.index', ['month' => '2025-07']), self::AJAX)->getContent();
        $this->assertStringContainsString('Untransfer All (1)', $page, 'Only the one not untransferred before counts');

        // Login check for the month first, then the untransfer.
        $this->putJson(route('payroll.untransfer-all', ['month' => '2025-07']), [], self::AJAX)->assertStatus(422);
        $this->postJson(route('payroll.untransfer-all.verify'), ['month' => '2025-07', 'email' => $this->admin()->email, 'password' => 'nope'], self::AJAX)->assertStatus(422);
        $this->postJson(route('payroll.untransfer-all.verify'), ['month' => '2025-07', 'email' => $this->admin()->email, 'password' => 'password'], self::AJAX)->assertOk();
        $response = $this->putJson(route('payroll.untransfer-all', ['month' => '2025-07']), [], self::AJAX)->assertOk();
        $this->assertStringContainsString(__('messages.payroll.untransferred_all', ['count' => 1, 'month' => 'July 2025']), $response->json('message'));
        $this->assertStringContainsString('Untransfer Person', $response->json('message'), 'The one left transferred is named');
        $this->assertNotNull($response->json('task'), 'Done as a background task');
        $this->assertDatabaseHas('background_tasks', ['type' => \App\Models\BackgroundTask::TYPE_PAYROLL_UNTRANSFER_ALL, 'status' => \App\Models\BackgroundTask::DONE]);

        $this->assertTrue($secondRow->fresh()->isUntransferred());
        $this->assertSame($secondNet, (string) $secondRow->fresh()->net_pay, 'Amounts kept as paid');
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $first->fresh()->status);
        $this->assertNotSame(PayrollConstants::PAYROLL_PAID, $secondRow->fresh()->run->fresh()->status, 'The run is open again');
    }

    public function test_only_roles_with_the_permission_can_untransfer(): void
    {
        $row = $this->transferredSalary();
        $role = \App\Models\Role::create(['code' => 'payroll_no_untransfer', 'name' => 'Payroll without untransfer']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('code', ['dashboard.view', 'payroll.view', 'payroll.calculate'])->pluck('id'));
        $user = User::create(['name' => 'No Untransfer', 'email' => 'no.untransfer@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->actingAs($user);

        $this->postJson(route('payroll.employees.untransfer.verify', $row), ['email' => $user->email, 'password' => 'secret-pass'], self::AJAX)->assertForbidden();
        $this->putJson(route('payroll.employees.untransfer', $row), [], self::AJAX)->assertForbidden();
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $row->fresh()->status);
    }

    public function test_employee_category_is_required(): void
    {
        $this->actingAs($this->admin());
        $form = ['employee_code' => 'CATREQ', 'name' => 'Category Needed', 'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE];
        $this->post(route('employees.store'), $form)->assertSessionHasErrors('employee_category_id');
        $this->post(route('employees.store'), $form + ['employee_category_id' => $this->defaultCategoryId()])->assertSessionHasNoErrors();
    }
}
