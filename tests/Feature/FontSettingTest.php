<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The font and text size of every page come from Settings. */
class FontSettingTest extends TestCase
{
    use DatabaseTransactions;

    private function saveSettings(array $extra)
    {
        return $this->put(route('settings.update'), $extra + ['app_name' => 'Payroll', 'loader_style' => 'spinner', 'theme_mode' => 'light', 'accent_color' => '#d93d2f']);
    }

    public function test_font_picked_in_settings_is_used_on_every_page(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $this->get(route('settings.edit'))->assertOk()->assertSee('name="font_family"', false)->assertSee('name="font_size"', false);

        $this->saveSettings(['font_family' => 'noto_sans', 'font_size' => 'large'])->assertSessionHasNoErrors();
        $page = $this->get(route('salary-master.quick'))->assertOk()->getContent();
        $this->assertStringContainsString('family=Noto+Sans', $page, 'The font is loaded');
        $this->assertStringContainsString('--bs-font-sans-serif: "Noto Sans"', $page);
        $this->assertStringContainsString('--bs-body-font-size: 1rem', $page);

        // The login page uses it too.
        auth()->logout();
        $this->get(route('login'))->assertOk()->assertSee('--bs-font-sans-serif: "Noto Sans"', false);

        // A system font needs no download; an unknown one is refused.
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $this->saveSettings(['font_family' => 'system', 'font_size' => 'normal'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('fonts.googleapis.com', $this->get(route('dashboard'))->getContent());
        $this->saveSettings(['font_family' => 'comic_sans', 'font_size' => 'normal'])->assertSessionHasErrors('font_family');
        Cache::forget('app_settings');
    }

    public function test_reset_puts_every_setting_back_to_the_setup_values(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $this->saveSettings(['app_name' => 'Changed Name', 'accent_color' => '#000000', 'theme_mode' => 'dark', 'font_family' => 'poppins',
            'font_size' => 'xlarge', 'font_color' => 'black', 'show_compensatory_off' => '1'])->assertSessionHasNoErrors();
        $this->get(route('settings.edit'))->assertSee('Reset to default')->assertSee('Changed Name');

        $this->delete(route('settings.reset'))->assertSessionHasNoErrors()->assertRedirect(route('settings.edit'));

        $settings = app(\App\Repositories\SettingRepository::class)->all();
        foreach (['app_name', 'accent_color', 'theme_mode', 'font_family', 'font_size', 'font_color', 'show_compensatory_off'] as $key) {
            $this->assertEquals(config('payroll.defaults.' . $key), $settings[$key], "$key is back to its setup value");
        }
        $page = $this->get(route('dashboard'))->getContent();
        $this->assertStringContainsString(config('payroll.defaults.app_name'), $page);
        $this->assertStringNotContainsString('Poppins', $page);
        Cache::forget('app_settings');
    }

    public function test_hover_colours_come_from_settings(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $this->get(route('settings.edit'))->assertOk()->assertSee('name="hover_table_color"', false)->assertSee('name="hover_other_color"', false);
        $this->assertStringContainsString('--bs-table-hover-bg: ' . config('payroll.defaults.hover_table_color'), $this->get(route('dashboard'))->getContent());

        $this->saveSettings(['hover_table_color' => '#ffeeaa', 'hover_other_color' => '#ddeeff'])->assertSessionHasNoErrors();
        $page = $this->get(route('salary-master.quick'))->getContent();
        $this->assertStringContainsString('--bs-table-hover-bg: #ffeeaa', $page);
        $this->assertStringContainsString('.salary-master-row:hover > td { background: #ffeeaa; }', $page);
        $this->assertStringContainsString('.formula-suggest .list-group-item:not(.active):hover { background: #ddeeff; }', $page);
        $this->saveSettings(['hover_table_color' => 'blue'])->assertSessionHasErrors('hover_table_color');

        $this->delete(route('settings.reset'))->assertSessionHasNoErrors();
        $this->assertStringContainsString('--bs-table-hover-bg: ' . config('payroll.defaults.hover_table_color'), $this->get(route('dashboard'))->getContent());
        Cache::forget('app_settings');
    }

    public function test_text_colour_can_be_made_darker(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $this->get(route('settings.edit'))->assertOk()->assertSee('name="font_color"', false);
        $this->assertStringContainsString('--bs-body-color: #111111', $this->get(route('dashboard'))->getContent(), 'Black text by default');
        $this->saveSettings(['font_color' => 'default'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('--bs-body-color:', $this->get(route('dashboard'))->getContent(), 'Theme grey keeps the theme colours');

        $this->saveSettings(['font_color' => 'black'])->assertSessionHasNoErrors();
        $page = $this->get(route('salary-master.quick'))->getContent();
        $this->assertStringContainsString('--bs-body-color: #111111', $page);
        $this->assertStringContainsString('--bs-heading-color: #000000', $page);

        $this->saveSettings(['font_color' => 'custom', 'font_color_custom' => '#1a2b3c'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('--bs-body-color: #1a2b3c', $this->get(route('dashboard'))->getContent());
        $this->saveSettings(['font_color' => 'custom', 'font_color_custom' => 'red; }'])->assertSessionHasErrors('font_color_custom');

        // Dark mode keeps its own light text.
        $this->saveSettings(['font_color' => 'black', 'theme_mode' => 'dark'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('--bs-body-color:', $this->get(route('dashboard'))->getContent());
        Cache::forget('app_settings');
    }

    public function test_each_word_of_the_company_name_can_be_styled(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $this->get(route('settings.edit'))->assertOk()->assertSee('data-company-style', false)->assertSee('Style of each word');
        $name = 'Shree Baidyanath Jhansi';

        // No style yet: the payslip keeps its usual capitals.
        $this->saveSettings(['report_company_name' => $name])->assertSessionHasNoErrors();
        $this->assertSame('SHREE BAIDYANATH JHANSI', (string) \App\Support\CompanyName::html($name, \App\Support\CompanyName::CASE_UPPER));

        // Word 1 as typed, word 2 italic in capitals, word 3 small and underlined; junk is dropped.
        $styles = [
            ['bold' => true, 'italic' => false, 'underline' => false, 'case' => 'as_typed'],
            ['bold' => true, 'italic' => true, 'underline' => false, 'case' => 'upper', 'colour' => 'red'],
            ['bold' => false, 'italic' => false, 'underline' => true, 'case' => 'shouting'],
        ];
        $this->saveSettings(['report_company_name' => $name, 'report_company_style' => json_encode($styles)])->assertSessionHasNoErrors();
        $saved = \App\Support\CompanyName::styles();
        $this->assertSame('as_typed', $saved[2]['case'], 'Unknown case falls back to as typed');
        $this->assertArrayNotHasKey('colour', $saved[1]);

        $html = (string) \App\Support\CompanyName::html($name, \App\Support\CompanyName::CASE_UPPER);
        $this->assertStringContainsString('font-style:italic;text-decoration:none;text-transform:none">BAIDYANATH</span>', $html);
        $this->assertStringContainsString('font-weight:800;font-style:normal;text-decoration:none;text-transform:none">Shree</span>', $html);
        $this->assertStringContainsString('font-weight:400;font-style:normal;text-decoration:underline;text-transform:none">Jhansi</span>', $html);

        // Reset clears the styles too.
        $this->delete(route('settings.reset'))->assertSessionHasNoErrors();
        $this->assertSame([], \App\Support\CompanyName::styles());
        Cache::forget('app_settings');
    }
}
