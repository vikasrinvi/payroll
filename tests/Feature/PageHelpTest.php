<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Every master page has the (i) guide: what it is for, what to do, good to know, what you get. */
class PageHelpTest extends TestCase
{
    use DatabaseTransactions;

    public function test_master_pages_have_their_guide(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        // Extra Leave opens only with Compensatory Off switched on.
        app(\App\Repositories\SettingRepository::class)->save(['show_compensatory_off' => '1']);

        $pages = [
            '/employees' => 'employees', '/salary-master' => 'salary_master', '/departments' => 'departments',
            '/designations' => 'designations', '/holidays' => 'holidays', '/leaves' => 'leaves', '/leaves/extra' => 'leave_extra',
            '/payroll-rules' => 'statutory_rules', '/payroll-components' => 'formula_rules', '/users' => 'users',
            '/rbac' => 'roles', '/settings' => 'settings',
            '/' => 'dashboard', '/attendance' => 'attendance', '/attendance/quick' => 'quick_attendance', '/payroll' => 'salary_register',
            '/payroll-reports' => 'reports', '/activity-log' => 'activity_log', '/profile' => 'profile', '/grades' => 'grades',
            '/employee-categories' => 'employee_categories', '/imports' => 'imports', '/loans' => 'loans', '/settlements' => 'settlements',
        ];
        foreach ($pages as $url => $key) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('data-page-help="' . $key . '"', $html, "(i) button on $url");
            $this->assertStringContainsString('data-page-help-content="' . $key . '"', $html, "guide on $url");
            $this->assertStringContainsString(e(__('help.' . $key . '.purpose')), $html);
        }
    }
}
