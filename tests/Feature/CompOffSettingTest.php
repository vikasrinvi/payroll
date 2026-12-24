<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\User;
use App\Repositories\SettingRepository;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Compensatory Off is hidden everywhere until Settings → "Show Compensatory Off" is on. */
class CompOffSettingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    public function test_comp_off_hidden_by_default_and_shown_when_switched_on(): void
    {
        $this->assertNull(LeaveType::where('code', 'CO')->first(), 'Hidden by default');
        $this->get(route('attendance.quick', ['month' => '2025-07']))->assertOk()->assertDontSee('Compensatory Off');
        $this->get(route('settings.edit'))->assertOk()->assertSee('Show Compensatory Off (CO) leave');
        // Extra Leave stays (EL / CL / ML can still be raised), only without Comp Off.
        $this->get(route('leaves.applied'))->assertOk()->assertSee('Extra Leave')->assertDontSee('Extra Leave / Comp Off');
        $this->get(route('leaves.extra'))->assertOk()->assertDontSee('Comp Off');

        $this->put(route('settings.update'), ['app_name' => 'Payroll', 'loader_style' => 'spinner', 'theme_mode' => 'light', 'accent_color' => '#d93d2f', 'show_compensatory_off' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(LeaveType::where('code', 'CO')->first());
        $this->get(route('attendance.quick', ['month' => '2025-07']))->assertOk()->assertSee('Compensatory Off');
        $this->get(route('leaves.applied'))->assertOk()->assertSee('Extra Leave / Comp Off');
        $this->get(route('leaves.extra'))->assertOk();

        $this->put(route('settings.update'), ['app_name' => 'Payroll', 'loader_style' => 'spinner', 'theme_mode' => 'light', 'accent_color' => '#d93d2f', 'show_compensatory_off' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertNull(LeaveType::where('code', 'CO')->first());
    }

    public function test_existing_comp_off_entry_still_shows_its_type(): void
    {
        $co = LeaveType::withoutGlobalScope('comp_off')->where('code', 'CO')->firstOrFail();
        $entry = AttendanceEntry::withoutEvents(function () use ($co) {
            return AttendanceEntry::create(['employee_id' => Employee::firstOrFail()->id, 'attendance_date' => '2020-01-06',
                'status' => PayrollConstants::ATTENDANCE_LEAVE, 'leave_type_id' => $co->id, 'leave_day_part' => 'full']);
        });
        $this->assertSame('CO', $entry->fresh()->leaveType->code);
    }
}
