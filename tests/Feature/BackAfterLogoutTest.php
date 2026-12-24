<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The browser keeps no page: Back after logout / login asks the server again. */
class BackAfterLogoutTest extends TestCase
{
    use DatabaseTransactions;

    public function test_pages_are_not_kept_and_back_is_sent_on(): void
    {
        $login = $this->get(route('login'))->assertOk();
        $this->assertStringContainsString('no-store', $login->headers->get('Cache-Control'));

        $admin = Role::where('code', 'super_admin')->firstOrFail()->users()->firstOrFail();
        $this->actingAs($admin);
        $page = $this->get(route('dashboard'))->assertOk();
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        // Signed in: Back to the login page goes on to the app.
        $this->get(route('login'))->assertRedirect();

        // Signed out: Back to a page of the app goes to the login page.
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
