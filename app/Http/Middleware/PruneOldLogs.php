<?php

namespace App\Http\Middleware;

use App\Support\LogRetention;
use Closure;
use Illuminate\Http\Request;

/** Logs older than LOG_RETENTION_DAYS go by themselves (first request of the day; no cron is needed). */
class PruneOldLogs
{
    public function handle(Request $request, Closure $next)
    {
        LogRetention::pruneToday();

        return $next($request);
    }
}
