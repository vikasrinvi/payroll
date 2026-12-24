<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** A month's salary waits for the months before; Revert Attendance of a month until its salary is transferred. */
class MonthOrderAndRevertTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2019, 9, 10, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(string $code, ?int $category = null): Employee
    {
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => $code,
            'name' => 'Person ' . $code,
            'joining_date' => '2019-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
            'employee_category_id' => $category,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id,
            'effective_from' => '2019-01-01',
            'gross_monthly' => 31000,
            'basic_monthly' => 15500,
            'other_monthly' => 15500,
            'pf_applicable' => false,
            'esic_applicable' => false,
            'income_tax_applicable' => false,
            'status' => PayrollConstants::STATUS_ACTIVE,
        ]);

        return $employee;
    }

    private function fill(string $month): void
    {
        $this->markAttendance($month);
    }

    private function marks(Employee $employee, string $from, string $to): int
    {
        return AttendanceEntry::where('employee_id', $employee->id)->whereBetween('attendance_date', [$from, $to])->count();
    }

    public function test_next_month_waits_for_the_month_before_to_be_transferred(): void
    {
        config(['payroll.payroll_rules.require_previous_month_transfer' => true]);
        $employee = $this->employee('MO1');
        $this->fill('2019-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2019-07'])->assertSessionHasNoErrors();
        $july = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();

        // August: refused by the server, and the register says so with a popup and a way to July.
        $this->fill('2019-08');
        $response = $this->postJson(route('payroll.calculate'), ['period_month' => '2019-08'], self::AJAX)->assertStatus(422);
        $this->assertStringContainsString('July 2019', json_encode($response->json('errors')));
        $this->assertSame(1, PayrollEmployee::where('employee_id', $employee->id)->count());
        $this->putJson(route('payroll.release-all'), ['period_month' => '2019-08'], self::AJAX)->assertStatus(422);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2019-08'], self::AJAX)->assertStatus(422);
        $this->get(route('payroll.index', ['month' => '2019-08', 'cat' => ['']]))->assertOk()
            ->assertSee('data-blocked-text', false)->assertSee('Open July 2019');

        // July itself is free.
        $this->get(route('payroll.index', ['month' => '2019-07', 'cat' => ['']]))->assertOk()->assertDontSee('data-blocked-text', false);

        // July transferred: August goes through.
        $this->putJson(route('payroll.employees.settle', $july), [], self::AJAX)->assertOk();
        $this->get(route('payroll.index', ['month' => '2019-08', 'cat' => ['']]))->assertOk()->assertDontSee('data-blocked-text', false);
        // Untransferred again: it holds the next month back until it is transferred once more.
        $july->fresh()->update(['status' => PayrollConstants::PAYROLL_CALCULATED, 'untransferred_at' => now()]);
        $this->postJson(route('payroll.calculate'), ['period_month' => '2019-08'], self::AJAX)->assertStatus(422);
        $july->fresh()->update(['status' => PayrollConstants::PAYROLL_PAID]);

        $this->post(route('payroll.calculate'), ['period_month' => '2019-08'])->assertSessionHasNoErrors();
        $this->assertSame(2, PayrollEmployee::where('employee_id', $employee->id)->count());
    }

    public function test_revert_takes_the_month_back_but_never_a_transferred_salary(): void
    {
        $paid = $this->employee('RV1');
        $draft = $this->employee('RV2');
        $this->fill('2019-07');
        $this->post(route('payroll.calculate'), ['period_month' => '2019-07'])->assertSessionHasNoErrors();
        $this->putJson(route('payroll.employees.settle', PayrollEmployee::where('employee_id', $paid->id)->firstOrFail()), [], self::AJAX)->assertOk();
        $paidBefore = $this->marks($paid, '2019-07-01', '2019-07-31');
        $august = AttendanceEntry::create(['employee_id' => $draft->id, 'attendance_date' => '2019-08-01', 'status' => PayrollConstants::ATTENDANCE_PRESENT]);
        $this->assertGreaterThan(0, $paidBefore);

        $this->postJson(route('attendance.revert-month'), ['month' => '2019-07', 'back' => 'sheet'], self::AJAX)->assertOk();

        $this->assertSame(0, $this->marks($draft, '2019-07-01', '2019-07-31'));
        $this->assertSame($paidBefore, $this->marks($paid, '2019-07-01', '2019-07-31'), 'Transferred salary: attendance stays');
        $this->assertNotNull($august->fresh(), 'Only that month');

        // Its draft salary cannot go out on the old attendance.
        $row = PayrollEmployee::where('employee_id', $draft->id)->firstOrFail();
        $this->putJson(route('payroll.employees.settle', $row), [], self::AJAX)->assertStatus(422);

        // Filled again: it can be saved over the reverted days.
        $this->fill('2019-07');
        $this->assertGreaterThan(0, $this->marks($draft, '2019-07-01', '2019-07-31'));
    }

    public function test_revert_follows_the_category_and_keeps_approved_leave(): void
    {
        $office = EmployeeCategory::create(['code' => 'ROF', 'name' => 'Revert Office', 'status' => 1]);
        $field = EmployeeCategory::create(['code' => 'RFL', 'name' => 'Revert Field', 'status' => 1]);
        $one = $this->employee('RC1', $office->id);
        $two = $this->employee('RC2', $field->id);
        $this->fill('2019-07');
        $type = LeaveType::where('code', 'CL')->firstOrFail();
        LeaveRequest::create(['employee_id' => $one->id, 'leave_type_id' => $type->id, 'start_date' => '2019-07-10', 'end_date' => '2019-07-10',
            'days' => 1, 'status' => PayrollConstants::LEAVE_APPROVED, 'reason' => 'Test']);
        AttendanceEntry::where('employee_id', $one->id)->whereDate('attendance_date', '2019-07-10')->get()->each->delete();
        AttendanceEntry::create(['employee_id' => $one->id, 'attendance_date' => '2019-07-10', 'status' => PayrollConstants::ATTENDANCE_LEAVE, 'leave_type_id' => $type->id, 'leave_day_part' => 'full']);

        $summary = app(AttendanceRepository::class)->revertSummary('2019-07');
        $this->assertSame(1, $summary[(string) $office->id]['revert']);

        $this->postJson(route('attendance.revert-month'), ['month' => '2019-07', 'back' => 'quick', 'cat' => [(string) $office->id]], self::AJAX)->assertOk();
        $this->assertSame(1, $this->marks($one, '2019-07-01', '2019-07-31'), 'Only the approved leave day stays');
        $this->assertGreaterThan(1, $this->marks($two, '2019-07-01', '2019-07-31'), 'The other category is not touched');
        $this->assertArrayNotHasKey((string) $office->id, app(AttendanceRepository::class)->revertSummary('2019-07'), 'Nothing left: the button is off');
    }

    public function test_button_on_the_pages_and_its_permission(): void
    {
        $employee = $this->employee('RB1');
        $this->get(route('attendance.index', ['month' => '2019-07']))->assertOk()->assertSee('data-month-revert', false)->assertSee('Revert Attendance');
        $this->get(route('attendance.quick', ['month' => '2019-07']))->assertOk()->assertSee('data-month-revert', false);

        $role = \App\Models\Role::create(['code' => 'att-view-only', 'name' => 'Attendance viewer', 'status' => 1]);
        $role->permissions()->sync(\App\Models\Permission::whereIn('code', ['attendance.view', 'quick_attendance.view'])->pluck('id'));
        $viewer = User::factory()->create();
        $viewer->roles()->sync([$role->id]);
        $this->actingAs($viewer)->postJson(route('attendance.revert-month'), ['month' => '2019-07'], self::AJAX)->assertStatus(403);
        $this->get(route('attendance.index', ['month' => '2019-07']))->assertOk()->assertDontSee('data-month-revert', false);
    }
}
