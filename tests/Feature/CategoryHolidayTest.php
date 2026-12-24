<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\Holiday;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\CategoryAccess;
use App\Support\HolidayCalendar;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A holiday is for every Employee Category (no category) or for one. A category user sees the holidays for
 * everyone and their own category's, and may add, change or remove only their own category's: not the ones
 * for everyone, nor another category's, nor the weekly off (company-wide).
 */
class CategoryHolidayTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private EmployeeCategory $field;
    private EmployeeCategory $office;
    private Employee $fieldEmployee;
    private Employee $officeEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 11, 13, 10));
        $this->actingAs($this->admin());
        $this->field = EmployeeCategory::firstOrCreate(['name' => 'Factory'], ['code' => 'FAC', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->office = EmployeeCategory::firstOrCreate(['name' => 'HQ Staff'], ['code' => 'HQ', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->fieldEmployee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'HOL1',
            'name' => 'Factory Raju', 'joining_date' => '2026-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $this->field->id]);
        $this->officeEmployee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'HOL2',
            'name' => 'HQ Sunita', 'joining_date' => '2026-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $this->office->id]);
        HolidayCalendar::forget();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        HolidayCalendar::forget();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    /** A Factory role made by Super Admin on Roles & Permissions, and a user with it. */
    private function factoryUser(array $codes = ['dashboard.view', 'employees.view', 'attendance.view', 'attendance.manage']): User
    {
        $this->actingAs($this->admin());
        $this->post(route('rbac.roles.store'), [
            'code' => 'admin', 'name' => 'Admin', 'status' => 1, 'group' => (string) $this->field->id,
            'permissions' => Permission::whereIn('code', $codes)->pluck('id')->all(),
        ])->assertSessionHasNoErrors();
        $role = Role::where('employee_category_id', $this->field->id)->where('name', 'Admin')->firstOrFail();
        $user = User::create(['name' => 'Factory Admin', 'email' => 'factory.admin@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->actingAs($user);

        return $user;
    }

    /** A holiday made as the app makes it (for every category when $categories is empty). */
    private function holiday(string $date, string $name, array $categories = [], string $type = 'company'): Holiday
    {
        return CategoryAccess::unlimited(function () use ($date, $name, $categories, $type) {
            return app(\App\Repositories\AttendanceRepository::class)->createHoliday([
                'holiday_date' => $date, 'name' => $name, 'type' => $type, 'status' => 1, 'categories' => $categories,
            ]);
        });
    }

    public function test_a_holiday_can_be_for_everyone_one_category_or_several(): void
    {
        $everyone = $this->holiday('2027-01-02', 'New Year Extra');
        $factoryOnly = $this->holiday('2027-01-03', 'Factory Day', [$this->field->id]);
        $both = $this->holiday('2027-01-05', 'Joint Day', [$this->field->id, $this->office->id]);

        $this->assertSame([], $everyone->categoryIds());
        $this->assertSame([$this->field->id], $factoryOnly->categoryIds());
        $this->assertSame('All categories', $everyone->forLabel());
        $this->assertSame('Factory', $factoryOnly->forLabel());
        $this->assertSame('Factory, HQ Staff', $both->forLabel());
    }

    public function test_an_employee_sees_only_the_holidays_for_everyone_and_their_own_categories(): void
    {
        $this->holiday('2027-01-02', 'New Year Extra');
        $this->holiday('2027-01-03', 'Factory Day', [$this->field->id]);
        $this->holiday('2027-01-04', 'HQ Day', [$this->office->id]);
        $this->holiday('2027-01-05', 'Joint Day', [$this->field->id, $this->office->id]);

        $start = Carbon::create(2027, 1, 1);
        $end = Carbon::create(2027, 1, 31);
        $this->assertSame(['2027-01-02', '2027-01-03', '2027-01-05'], HolidayCalendar::forEmployee($this->fieldEmployee, $start, $end)->keys()->sort()->values()->all());
        $this->assertSame(['2027-01-02', '2027-01-04', '2027-01-05'], HolidayCalendar::forEmployee($this->officeEmployee, $start, $end)->keys()->sort()->values()->all());
    }

    public function test_attendance_sheet_marks_holiday_only_for_that_categorys_employees(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 20, 10)); // the 17th must be in the past to mark it
        $this->holiday('2026-11-17', 'Factory Day', [$this->field->id]);
        $this->actingAs($this->admin());

        $this->postJson(route('attendance.bulk'), [
            'month' => '2026-11',
            'status' => [
                $this->fieldEmployee->id => ['2026-11-17' => 'present'],
                $this->officeEmployee->id => ['2026-11-17' => 'present'],
            ],
        ], self::AJAX)->assertOk();

        $fieldEntry = \App\Models\AttendanceEntry::where('employee_id', $this->fieldEmployee->id)->where('attendance_date', '2026-11-17')->first();
        $officeEntry = \App\Models\AttendanceEntry::where('employee_id', $this->officeEmployee->id)->where('attendance_date', '2026-11-17')->first();
        $this->assertSame(PayrollConstants::ATTENDANCE_HOLIDAY, (int) $fieldEntry->status, 'Factory employee: holiday, even though marked present');
        $this->assertSame(PayrollConstants::ATTENDANCE_PRESENT, (int) $officeEntry->status, 'HQ employee: not their holiday, stays present');
    }

    public function test_leave_days_count_a_category_holiday_only_for_that_categorys_employee(): void
    {
        $this->holiday('2026-11-17', 'Factory Day', [$this->field->id]);
        $attendance = app(\App\Repositories\AttendanceRepository::class);

        // Mon 16 to Wed 18 Nov 2026: Factory Day (17th) is a paid day off for the Factory employee only.
        $this->assertSame(2.0, $attendance->countLeaveDays('2026-11-16', '2026-11-18', $this->fieldEmployee->id));
        $this->assertSame(3.0, $attendance->countLeaveDays('2026-11-16', '2026-11-18', $this->officeEmployee->id));
    }

    public function test_internal_user_makes_one_holiday_for_two_categories(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('holidays.store'), ['name' => 'Two Plants Day', 'holiday_date' => '2026-11-18', 'type' => 'company', 'status' => 1,
            'categories' => [$this->field->id, $this->office->id]], self::AJAX)->assertOk();

        $holiday = Holiday::where('name', 'Two Plants Day')->firstOrFail();
        $this->assertSame(collect([$this->field->id, $this->office->id])->sort()->values()->all(), $holiday->categoryIds());
    }

    public function test_a_category_user_creates_a_holiday_for_their_own_category_only(): void
    {
        $this->factoryUser();

        // Even if the form sends another category too, a category user's holiday is only their own.
        $this->post(route('holidays.store'), ['name' => 'Diwali Mela', 'holiday_date' => '2026-11-20', 'type' => 'public', 'status' => 1,
            'categories' => [$this->office->id]], self::AJAX)->assertOk();

        $holiday = Holiday::where('name', 'Diwali Mela')->firstOrFail();
        $this->assertSame([$this->field->id], $holiday->categoryIds());
    }

    public function test_a_category_user_cannot_make_a_holiday_for_another_category_directly(): void
    {
        $this->factoryUser();

        try {
            app(\App\Repositories\AttendanceRepository::class)->createHoliday(['holiday_date' => '2026-11-21', 'name' => 'Sneak', 'type' => 'public', 'status' => 1,
                'categories' => [$this->office->id]]);
            $this->fail('A Factory user cannot make an HQ Staff holiday');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
    }

    public function test_a_category_user_cannot_change_or_delete_a_holiday_for_everyone_or_several_categories(): void
    {
        $everyone = $this->holiday('2026-11-22', 'Christmas Extra', [], 'public');
        $joint = $this->holiday('2026-11-23', 'Joint Day', [$this->field->id, $this->office->id]);
        $this->factoryUser();

        foreach ([$everyone, $joint] as $holiday) {
            $this->put(route('holidays.update', $holiday), ['name' => 'Renamed', 'holiday_date' => $holiday->holiday_date->toDateString(), 'type' => 'public', 'status' => 1])
                ->assertSessionHasNoErrors()->assertStatus(403);
            $this->delete(route('holidays.destroy', $holiday))->assertStatus(403);
            $this->assertNotSame('Renamed', $holiday->fresh()->name);
            $this->assertSame(PayrollConstants::STATUS_ACTIVE, $holiday->fresh()->status, 'Not marked inactive either');
        }
    }

    public function test_a_category_user_cannot_make_or_change_the_weekly_off(): void
    {
        $this->factoryUser();

        $this->postJson(route('holidays.store'), ['name' => '', 'type' => 'weekly_off', 'weekday' => 1, 'status' => 1], self::AJAX)
            ->assertStatus(422);
    }

    public function test_holidays_on_one_date_must_not_share_a_category(): void
    {
        $this->holiday('2026-11-15', 'Factory Founding Day', [$this->field->id]);
        $this->actingAs($this->admin());

        // Same date, another category: allowed.
        $this->post(route('holidays.store'), ['name' => 'HQ Founding Day', 'holiday_date' => '2026-11-15', 'type' => 'company', 'status' => 1,
            'categories' => [$this->office->id]])->assertSessionHasNoErrors();
        // Same date, sharing Factory (with another category too): refused.
        $this->post(route('holidays.store'), ['name' => 'Another', 'holiday_date' => '2026-11-15', 'type' => 'company', 'status' => 1,
            'categories' => [$this->field->id]])->assertSessionHasErrors('holiday_date');
        // Same date, for everyone: refused (it would double up with both).
        $this->post(route('holidays.store'), ['name' => 'Everyone', 'holiday_date' => '2026-11-15', 'type' => 'company', 'status' => 1])
            ->assertSessionHasErrors('holiday_date');
    }

    public function test_a_categorys_holiday_on_a_date_already_a_holiday_for_everyone_is_refused(): void
    {
        $this->holiday('2027-01-06', 'Extra Holiday', [], 'public');

        $this->actingAs($this->admin());
        $this->post(route('holidays.store'), ['name' => 'Factory Extra Holiday', 'holiday_date' => '2027-01-06', 'type' => 'company', 'status' => 1,
            'categories' => [$this->field->id]])->assertSessionHasErrors('holiday_date');
    }

    public function test_editing_a_holiday_keeps_or_changes_its_categories(): void
    {
        $holiday = $this->holiday('2026-11-19', 'Joint Day', [$this->field->id]);
        $this->actingAs($this->admin());

        $this->put(route('holidays.update', $holiday), ['name' => 'Joint Day', 'holiday_date' => '2026-11-19', 'type' => 'company', 'status' => 1,
            'categories' => [$this->field->id, $this->office->id]])->assertSessionHasNoErrors();
        $this->assertSame(collect([$this->field->id, $this->office->id])->sort()->values()->all(), $holiday->fresh()->categoryIds());

        // Nothing picked: for everyone again.
        $this->put(route('holidays.update', $holiday), ['name' => 'Joint Day', 'holiday_date' => '2026-11-19', 'type' => 'company', 'status' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame([], $holiday->fresh()->categoryIds());
    }

    public function test_quick_holiday_calendar_saves_several_dates_for_several_categories_at_once(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('holidays.quick'), [
            'categories' => [$this->field->id, $this->office->id],
            'holidays' => [
                ['date' => '2026-11-20', 'name' => 'Local Fair', 'type' => 'public'],
                ['date' => '2026-11-21', 'name' => 'Local Fair Extra', 'type' => 'company'],
            ],
        ], self::AJAX)->assertOk();

        $this->assertSame(2, Holiday::where('name', 'like', 'Local Fair%')->count());
        $this->assertSame(collect([$this->field->id, $this->office->id])->sort()->values()->all(), Holiday::where('name', 'Local Fair')->firstOrFail()->categoryIds());
    }

    public function test_quick_holiday_calendar_of_a_category_user_is_for_their_category(): void
    {
        $this->factoryUser();
        $this->post(route('holidays.quick'), [
            'holidays' => [['date' => '2026-11-20', 'name' => 'Local Fair', 'type' => 'public']],
        ], self::AJAX)->assertOk();

        $this->assertSame([$this->field->id], Holiday::where('name', 'Local Fair')->firstOrFail()->categoryIds());
    }

    public function test_quick_holiday_calendar_rejects_a_date_that_already_has_a_holiday(): void
    {
        $this->holiday('2026-11-20', 'Already There', [$this->field->id], 'public');
        $this->factoryUser();

        $this->postJson(route('holidays.quick'), [
            'holidays' => [['date' => '2026-11-20', 'name' => 'New One', 'type' => 'public']],
        ], self::AJAX)->assertStatus(422);
    }

    public function test_calendar_endpoint_lists_only_holidays_the_user_may_see(): void
    {
        $this->holiday('2026-11-10', 'Factory Day', [$this->field->id]);
        $this->holiday('2026-11-12', 'HQ Day', [$this->office->id]);
        $this->holiday('2026-11-13', 'Joint Day', [$this->field->id, $this->office->id]);
        $this->factoryUser();

        $labels = collect($this->getJson(route('holidays.calendar') . '?year=2026', self::AJAX)->assertOk()->json('holidays'))->pluck('date')->all();
        $this->assertContains('2026-11-10', $labels);
        $this->assertContains('2026-11-13', $labels);
        $this->assertNotContains('2026-11-12', $labels);
    }

    public function test_internal_user_sees_every_categorys_holiday_on_the_sheet_header(): void
    {
        $this->holiday('2026-11-10', 'Factory Day', [$this->field->id]);
        $this->actingAs($this->admin());

        $html = $this->get(route('attendance.index') . '?month=2026-11')->assertOk()->content();
        $this->assertStringContainsString('Factory Day', $html);
    }
}
