<?php

namespace Tests\Feature;

use App\Support\CsvCell;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_is_blocked_for_a_minute_after_five_wrong_passwords(): void
    {
        $email = config('payroll_permissions.admin_user.email');
        RateLimiter::clear(strtolower($email) . '|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => $email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        // Even the right password waits now.
        $this->post(route('login.store'), ['email' => $email, 'password' => config('payroll_permissions.admin_user.password')])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        RateLimiter::clear(strtolower($email) . '|127.0.0.1');
    }

    public function test_csv_text_cannot_run_as_excel_formula(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", CsvCell::safe('=HYPERLINK("x")'));
        $this->assertSame('-1500.50', CsvCell::safe('-1500.50'));
        $this->assertSame('Manish', CsvCell::safe('Manish'));
        $this->assertSame(25.5, CsvCell::safe(25.5));
    }
}
