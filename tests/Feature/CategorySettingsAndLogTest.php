<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Repositories\SettingRepository;
use App\Support\ActivityLogger;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Settings and Activity Log by Employee Category: a category user's Settings are their category's own (the
 * company settings stay for everyone else), and their Activity Log shows only their category's entries.
 */
class CategorySettingsAndLogTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private EmployeeCategory $field;
    private EmployeeCategory $office;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 11, 13, 10));
        $this->actingAs($this->admin());
        $this->field = EmployeeCategory::firstOrCreate(['name' => 'Factory'], ['code' => 'FAC', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->office = EmployeeCategory::firstOrCreate(['name' => 'HQ Staff'], ['code' => 'HQ', 'status' => PayrollConstants::STATUS_ACTIVE]);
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

    /** A user with a role of $category made on Roles & Permissions. */
    private function categoryUser(EmployeeCategory $category, string $email, array $codes): User
    {
        $this->actingAs($this->admin());
        $this->post(route('rbac.roles.store'), [
            'code' => 'admin', 'name' => 'Admin', 'status' => 1, 'group' => (string) $category->id,
            'permissions' => Permission::whereIn('code', $codes)->pluck('id')->all(),
        ])->assertSessionHasNoErrors();
        $role = Role::where('employee_category_id', $category->id)->where('name', 'Admin')->firstOrFail();
        $user = User::create(['name' => $category->name . ' Admin', 'email' => $email, 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function settings(): array
    {
        $repository = app(SettingRepository::class);
        $repository->forget();

        return $repository->all();
    }

    public function test_a_category_users_settings_are_for_their_category_only(): void
    {
        $companyName = $this->settings()['app_name'];
        $factory = $this->categoryUser($this->field, 'factory.settings@payroll.local', ['dashboard.view', 'settings.view', 'settings.update']);
        $hq = $this->categoryUser($this->office, 'hq.settings@payroll.local', ['dashboard.view', 'settings.view']);

        $this->actingAs($factory);
        $this->get(route('settings.edit'))->assertOk()->assertSee('Factory settings')->assertDontSee('id="settingsDefaultCategory"', false);
        $this->put(route('settings.update'), ['app_name' => 'Factory Payroll', 'report_company_name' => 'Baidyanath Factory'], self::AJAX)->assertOk();

        $this->assertSame('Factory Payroll', $this->settings()['app_name'], 'Factory users see their own name');
        $this->assertSame('Baidyanath Factory', $this->settings()['report_company_name']);
        // Only what differs from the company is kept for the category: a later company change still reaches it.
        $this->assertFalse(\App\Models\CategorySetting::where('employee_category_id', $this->field->id)->where('key', 'show_compensatory_off')->exists());

        $this->actingAs($this->admin());
        $this->assertSame($companyName, $this->settings()['app_name'], 'The company settings did not change');
        $this->actingAs($hq);
        $this->assertSame($companyName, $this->settings()['app_name'], 'Another category keeps the company settings');

        // Reset: Factory is back on the company settings.
        $this->actingAs($factory);
        $this->delete(route('settings.reset'), [], self::AJAX)->assertOk();
        $this->assertSame($companyName, $this->settings()['app_name']);
    }

    public function test_a_category_users_look_for_everyone_is_for_their_category(): void
    {
        $companyAccent = $this->settings()['accent_color'] ?? null;
        $factory = $this->categoryUser($this->field, 'factory.look@payroll.local', ['dashboard.view', 'settings.view', 'settings.update']);
        $other = $this->categoryUser($this->office, 'hq.look@payroll.local', ['dashboard.view']);
        $accent = '#123456';

        $this->actingAs($factory);
        $look = collect(app(SettingRepository::class)->all())->only(SettingRepository::PERSONAL_KEYS)->all();
        $this->put(route('settings.look.update'), array_merge($look, ['accent_color' => $accent, 'apply_to' => 'everyone']), self::AJAX)->assertOk();
        $this->assertSame($accent, $this->settings()['accent_color']);

        $this->actingAs($other);
        $this->assertSame($companyAccent, $this->settings()['accent_color'] ?? null);
    }

    public function test_a_category_user_sees_only_their_categorys_activity(): void
    {
        $fieldEmployee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'LOGF1', 'name' => 'Factory Log',
            'joining_date' => '2026-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $this->field->id]);
        $officeEmployee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'LOGH1', 'name' => 'HQ Log',
            'joining_date' => '2026-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $this->office->id]);
        app(ActivityLogger::class)->flush();

        $fieldLog = ActivityLog::where('subject_type', 'Employee')->where('subject_id', $fieldEmployee->id)->latest('id')->firstOrFail();
        $officeLog = ActivityLog::where('subject_type', 'Employee')->where('subject_id', $officeEmployee->id)->latest('id')->firstOrFail();
        $this->assertSame([$this->field->id], $fieldLog->category_ids, 'An Internal user\'s change is stamped with the employee\'s category');
        $this->assertSame([$this->office->id], $officeLog->category_ids);

        $factory = $this->categoryUser($this->field, 'factory.log@payroll.local', ['dashboard.view', 'activity_log.view']);
        $this->assertTrue($factory->fresh()->canAccess('activity_log.view'), 'A category role may have the Activity Log');
        $this->actingAs($factory);
        $html = $this->get(route('activity-log.index', ['search' => ' Log']))->assertOk()->content();
        $this->assertStringContainsString('LOGF1', $html);
        $this->assertStringNotContainsString('LOGH1', $html);

        // Their own action is stamped with their category, even on something company-wide.
        app(ActivityLogger::class)->log('reports', 'viewed', 'Factory own report');
        $this->assertSame([$this->field->id], ActivityLog::where('subject_label', 'Factory own report')->firstOrFail()->category_ids);
        $this->get(route('activity-log.index', ['search' => 'Factory own report']))->assertOk()->assertSee('Factory own report');

        // The Internal user sees both.
        $this->actingAs($this->admin());
        $html = $this->get(route('activity-log.index', ['search' => ' Log']))->assertOk()->content();
        $this->assertStringContainsString('LOGF1', $html);
        $this->assertStringContainsString('LOGH1', $html);
    }

    public function test_holiday_entries_follow_the_holidays_categories(): void
    {
        $holiday = app(\App\Repositories\AttendanceRepository::class)->createHoliday([
            'holiday_date' => '2026-11-27', 'name' => 'Joint Log Day', 'type' => 'company', 'status' => 1,
            'categories' => [$this->field->id, $this->office->id],
        ]);
        app(ActivityLogger::class)->flush();

        $log = ActivityLog::where('subject_type', 'Holiday')->where('subject_id', $holiday->id)->latest('id')->firstOrFail();
        $this->assertSame(collect([$this->field->id, $this->office->id])->sort()->values()->all(), $log->category_ids);
        $this->assertArrayHasKey('Holiday For', $log->changes);
    }
}
