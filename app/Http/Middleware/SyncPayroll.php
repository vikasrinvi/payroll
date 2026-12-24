<?php

namespace App\Http\Middleware;

use App\Support\PayrollSync;
use Closure;
use Illuminate\Http\Request;

/** After a save, brings salaries of the changed employee-months up to date (see App\Support\PayrollSync). */
class SyncPayroll
{
    private PayrollSync $sync;

    public function __construct(PayrollSync $sync)
    {
        $this->sync = $sync;
    }

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (! $this->sync->hasPending()) {
            return $response;
        }
        try {
            // Many salaries (a whole sheet saved): in the background, so the page does not wait.
            if ($this->sync->isLarge() && config('queue.default') !== 'sync') {
                return $this->inBackground($request, $response);
            }
            $this->sync->flush();
        } catch (\Throwable $e) {
            // The save itself is done; the salary is brought up to date by Recalculate.
            report($e);
        }

        return $response;
    }

    private function inBackground(Request $request, $response)
    {
        $state = $this->sync->takePending();
        $count = count($state['pending']) + count($state['ranges']) + count($state['drafts']) + count($state['months']);
        $task = app(\App\Services\BackgroundTaskService::class)->start($request->user(), \App\Models\BackgroundTask::TYPE_PAYROLL_SYNC,
            __('messages.tasks.label_payroll_sync', ['count' => $count]), \App\Jobs\SyncPayrollJob::class, ['state' => $state]);
        // An AJAX save follows it in the task box (public/js/tasks.js).
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $data = $response->getData(true);
            if (is_array($data) && empty($data['task'])) {
                $data['task'] = $task->toClient();
                $data['message'] = trim(($data['message'] ?? '') . ' ' . __('messages.tasks.payroll_sync_started'));
                $response->setData($data);
            }
        }

        return $response;
    }
}
