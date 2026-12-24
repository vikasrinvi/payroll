<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The (i) panels show their help text: every field_help.pages key used in a view has a text
 * (a key with no text would be printed as it is, e.g. "field_help.pages.settings.logo").
 */
class FieldHelpTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_page_help_key_in_the_views_has_a_text(): void
    {
        $views = (new \Symfony\Component\Finder\Finder())->files()->in(resource_path('views'))->name('*.blade.php');
        $found = 0;
        foreach ($views as $view) {
            preg_match_all("/field_help\.pages\.[a-z_.]+/", $view->getContents(), $keys);
            foreach ($keys[0] as $key) {
                $found++;
                $this->assertNotSame($key, __($key), $view->getRelativePathname());
            }
        }
        $this->assertGreaterThan(0, $found);
    }

    public function test_the_settings_panel_shows_the_text_not_the_key(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());

        $this->get(route('settings.edit'))->assertOk()
            ->assertDontSee('field_help.pages', false)
            ->assertSee(__('field_help.pages.settings.app_name'), false);
    }
}
