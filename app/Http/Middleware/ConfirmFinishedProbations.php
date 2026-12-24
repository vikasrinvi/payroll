<?php

namespace App\Http\Middleware;

use App\Repositories\EmployeeRepository;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Probation over -> status becomes Active by itself. Checked once a day on the first
 * request, so it works even when no scheduler (cron) runs on the server.
 */
class ConfirmFinishedProbations
{
    /**
     * @param  \Illuminate\Http\Request  $request
     */
    public function handle($request, Closure $next)
    {
        if (Cache::add('probation-confirmed:' . now()->toDateString(), true, now()->endOfDay())) {
            // Every category's employees, whoever opens the first page of the day.
            \App\Support\CategoryAccess::unlimited(function () {
                app(EmployeeRepository::class)->confirmFinishedProbations();
            });
        }

        return $next($request);
    }
}
