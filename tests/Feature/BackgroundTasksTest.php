<?php

namespace Tests\Feature;

use App\Models\BackgroundTask;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Long work goes to the background queue: started at once, followed, and its file opened when ready. */
class BackgroundTasksTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
        $this->actingAs($this->admin);
        // The real queue, but no worker started from the test: the job is run below by hand.
        config(['queue.default' => 'database']);
        putenv('QUEUE_PHP_BINARY=/bin/true');
    }

    protected function tearDown(): void
    {
        putenv('QUEUE_PHP_BINARY');
        parent::tearDown();
    }

    public function test_a_csv_export_starts_in_the_background_and_its_file_is_ready_later(): void
    {
        $response = $this->getJson(route('tables.export', 'departments'), ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(202);
        $taskId = $response->json('task.id');
        $this->assertStringContainsString('started in the background', $response->json('message'));
        $task = BackgroundTask::findOrFail($taskId);
        $this->assertSame(BackgroundTask::QUEUED, $task->status);
        $this->assertTrue(DB::table('jobs')->exists(), 'Waiting in the queue');
        $this->get(route('tasks.wait', $task))->assertOk()->assertSee($task->label);

        // The worker runs it: done, with its CSV.
        Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);
        $task->refresh();
        $this->assertSame(BackgroundTask::DONE, $task->status, (string) $task->message);
        $status = $this->getJson(route('tasks.show', $task))->assertOk()->json('task');
        $this->assertTrue($status['finished']);
        $this->assertNotNull($status['file_url']);
        $csv = $this->downloaded($this->get(route('tasks.file', ['task' => $task, 'download' => 1]))->assertOk());
        $this->assertStringContainsString('Department', $csv);
        $this->assertContains($taskId, collect($this->getJson(route('tasks.mine'))->json('tasks'))->pluck('id')->all());

        // Someone else cannot see or open it.
        $other = User::create(['name' => 'Other', 'email' => uniqid() . '@example.test', 'password' => bcrypt(uniqid())]);
        $this->actingAs($other)->getJson(route('tasks.show', $task))->assertForbidden();
        $this->get(route('tasks.file', $task))->assertForbidden();
    }

    public function test_a_failed_job_says_why(): void
    {
        $task = app(\App\Services\BackgroundTaskService::class)->start($this->admin, BackgroundTask::TYPE_PAYROLL_CALCULATE, 'Salary calculation for nothing',
            \App\Jobs\CalculatePayrollJob::class, ['month' => 'not-a-month']);
        Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);
        $task->refresh();
        $this->assertSame(BackgroundTask::FAILED, $task->status);
        $this->assertNotEmpty($task->message);
        $this->assertFalse($this->getJson(route('tasks.show', $task))->json('task.file_url') !== null);
    }

    public function test_generated_files_older_than_a_day_are_deleted(): void
    {
        $folder = storage_path('app/task-files');
        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $old = $folder . '/old-test-file.csv';
        $new = $folder . '/new-test-file.csv';
        file_put_contents($old, 'old');
        file_put_contents($new, 'new');
        touch($old, time() - 25 * 3600);

        \App\Support\GeneratedFiles::prune();

        $this->assertFileDoesNotExist($old, 'Older than a day: deleted');
        $this->assertFileExists($new, 'Made today: kept');
        $this->assertStringContainsString('Deleted', \Illuminate\Support\Facades\Artisan::call('payroll:clean-files') === 0 ? \Illuminate\Support\Facades\Artisan::output() : '');
    }
}
