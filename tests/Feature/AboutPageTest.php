<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Admin → About Software: every module in order, with its steps, what it needs and the release history. */
class AboutPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_about_page_lists_every_module_in_order_with_releases(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $html = $this->get(route('about'))->assertOk()->getContent();

        $this->assertStringContainsString('About Software', $html, 'In the menu');
        $modules = __('about.modules');
        foreach ($modules as $module) {
            $this->assertStringContainsString(e($module['name']), $html);
        }
        // In the order given, numbered 1, 2, 3…
        $this->assertLessThan(strpos($html, 'id="about-salary_register"'), strpos($html, 'id="about-employees"'));
        $this->assertStringContainsString('>' . count($modules) . '</div>', $html);
        // Every "needs first" points at a module on the page.
        $keys = collect($modules)->map(function ($module) {
            return $module['key'] ?? $module['help'];
        })->all();
        foreach ($modules as $module) {
            foreach ($module['depends'] as $key) {
                $this->assertContains($key, $keys, "Unknown module '$key' needed by {$module['name']}");
            }
        }
        foreach (__('about.releases') as $release) {
            $this->assertStringContainsString('v' . $release['version'], $html);
        }
        $this->assertStringContainsString(e(__('help.employees.steps')[0]), $html, 'Steps come from the page guides');
    }
}
