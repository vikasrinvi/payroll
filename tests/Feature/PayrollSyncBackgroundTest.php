<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\BackgroundTask;
use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use App\Support\PayrollSync;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** A big save hands the salary update to a background task (middleware SyncPayroll); the task brings it up to date. */
class PayrollSyncBackgroundTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 8, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_marked_work_moves_to_a_background_task_and_is_done_there(): void
    {
        $sync = app(PayrollSync::class);
        $sync->takePending();
        foreach (range(1, 30) as $id) {
            $sync->touch($id, '2025-07-01');
        }
        $this->assertTrue($sync->isLarge(), 'More than 25 employee-months');
        $sync->takePending();
        $sync->touch(1, '2025-07-01');
        $this->assertFalse($sync->isLarge());
        $sync->touchMonth('2025-07-01');
        $this->assertTrue($sync->isLarge(), 'A month for everyone');
        $sync->takePending();

        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => 'PSB1', 'name' => 'Sync Background',
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'gross_monthly' => 31000, 'basic_monthly' => 31000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false, 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->markAttendance('2025-07', $employee);
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $row = PayrollEmployee::where('employee_id', $employee->id)->firstOrFail();

        // A day turned absent without syncing; the task does the update.
        $sync->paused(function () use ($employee) {
            AttendanceEntry::where('employee_id', $employee->id)->whereDate('attendance_date', '2025-07-02')->update(['status' => PayrollConstants::ATTENDANCE_ABSENT]);
        });
        $sync->touch($employee->id, '2025-07-01');
        $task = app(\App\Services\BackgroundTaskService::class)->start(auth()->user(), BackgroundTask::TYPE_PAYROLL_SYNC, 'Sync', \App\Jobs\SyncPayrollJob::class,
            ['state' => $sync->takePending()]);
        $this->assertFalse($sync->hasPending());
        $this->assertSame(BackgroundTask::DONE, $task->status);
        $this->assertSame(__('messages.tasks.payroll_sync_done', ['count' => 1, 'corrections' => 0]), $task->message);
        $this->assertEquals(30000.0, (float) $row->fresh()->net_pay);
    }
}
