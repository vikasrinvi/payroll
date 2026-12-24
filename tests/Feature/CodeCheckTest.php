<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Live duplicate check for master codes. */
class CodeCheckTest extends TestCase
{
    use DatabaseTransactions;

    public function test_tells_whether_a_code_is_already_used(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());

        $this->getJson(route('code-check', ['table' => 'salary_treatments', 'code' => 'earning']))
            ->assertOk()->assertJsonPath('taken', true);
        $this->getJson(route('code-check', ['table' => 'salary_treatments', 'code' => 'something_new']))
            ->assertOk()->assertJsonPath('taken', false);
        $this->getJson(route('code-check', ['table' => 'users', 'code' => 'x']))->assertNotFound();

        $html = $this->get(route('payroll-components.index'))->assertOk()->getContent();
        // Name comes before Code, and Code knows its table.
        $this->assertLessThan(strpos($html, 'data-unique-table="payroll_components"'), strpos($html, 'name="name"'));
    }
}
