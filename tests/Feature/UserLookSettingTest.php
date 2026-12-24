<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The look (theme, colours, font) a user saves is theirs only; the company default applies to everyone else. */
class UserLookSettingTest extends TestCase
{
    use DatabaseTransactions;

    private function look(array $extra = []): array
    {
        return $extra + [
            'loader_style' => 'spinner', 'theme_mode' => 'light', 'accent_color' => '#7367f0', 'font_family' => 'system',
            'font_size' => 'normal', 'font_color' => 'default', 'font_color_custom' => '#222222',
            'hover_table_color' => '#eeeeee', 'hover_other_color' => '#eeeeee',
        ];
    }

    private function staffUser(): User
    {
        $user = User::create(['name' => 'Look Tester', 'email' => 'look.tester@example.test', 'password' => bcrypt('secret-123')]);
        $user->roles()->attach(Role::where('code', 'employee')->firstOrFail());

        return $user->fresh();
    }

    private function admin(): User
    {
        return Role::where('code', 'super_admin')->firstOrFail()->users()->firstOrFail();
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    public function test_a_users_own_look_is_seen_only_by_that_user(): void
    {
        $admin = $this->admin();
        $staff = $this->staffUser();

        // A user with only "own profile" can open the page, sees only the look part, and saves for themself.
        $this->actingAs($staff);
        $this->get(route('settings.edit'))->assertOk()->assertSee('My look')->assertDontSee('Save company settings')
            ->assertDontSee('name="app_name"', false)->assertSee('You use the company default');
        $this->put(route('settings.look.update'), $this->look(['accent_color' => '#123456', 'theme_mode' => 'dark']))
            ->assertSessionHasNoErrors();
        $this->assertStringContainsString('--payroll-accent: #123456', $this->get(route('dashboard'))->getContent());
        $this->assertSame(2, UserSetting::where('user_id', $staff->id)->whereIn('key', ['accent_color', 'theme_mode'])->count());

        // Other users still see the company look.
        $this->actingAs($admin);
        $page = $this->get(route('dashboard'))->getContent();
        $this->assertStringNotContainsString('--payroll-accent: #123456', $page);

        // Staff cannot change the default for everyone, nor the company settings.
        $this->actingAs($staff);
        $this->put(route('settings.look.update'), $this->look(['apply_to' => 'everyone']))->assertForbidden();
        $this->put(route('settings.update'), ['app_name' => 'Hacked'])->assertForbidden();

        // The admin's default for everyone does not override the staff user's own look.
        $this->actingAs($admin);
        $this->put(route('settings.look.update'), $this->look(['apply_to' => 'everyone', 'accent_color' => '#abcdef']))
            ->assertSessionHasNoErrors();
        $this->assertStringContainsString('--payroll-accent: #abcdef', $this->get(route('dashboard'))->getContent());
        $this->actingAs($staff);
        $this->assertStringContainsString('--payroll-accent: #123456', $this->get(route('dashboard'))->getContent());

        // Use company default: the own look goes, the default applies.
        $this->get(route('settings.edit'))->assertSee('You use your own look');
        $this->delete(route('settings.look.reset'))->assertSessionHasNoErrors();
        $this->assertSame(0, UserSetting::where('user_id', $staff->id)->count());
        $this->assertStringContainsString('--payroll-accent: #abcdef', $this->get(route('dashboard'))->getContent());
    }

    public function test_saving_for_me_leaves_the_company_settings_alone(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $before = app(\App\Repositories\SettingRepository::class)->all()['accent_color'] ?? null;

        $this->put(route('settings.look.update'), $this->look(['apply_to' => 'me', 'accent_color' => '#0f0f0f']))
            ->assertSessionHasNoErrors();
        $this->assertSame($before, app(\App\Repositories\SettingRepository::class)->all()['accent_color'] ?? null);
        $this->assertSame('#0f0f0f', UserSetting::where('user_id', $admin->id)->where('key', 'accent_color')->value('value'));

        // A bad colour is refused.
        $this->put(route('settings.look.update'), $this->look(['accent_color' => 'red;}body{']))->assertSessionHasErrors('accent_color');
    }
}
