<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsurePermission
{
    /**
     * @param  string  $permission
     */
    public function handle(Request $request, Closure $next, $permission)
    {
        $user = $request->user();

        if ($user && $user->roles()->count() === 0) {
            return response()->view('access.pending', [
                'accessPending' => config('payroll.access_pending'),
            ]);
        }

        // "a|b": any one of these permissions is enough.
        $allowed = $user && collect(explode('|', $permission))->contains(function ($code) use ($user) {
            return $user->canAccess($code);
        });
        if (! $allowed) {
            abort(403, __('messages.auth.no_permission'));
        }

        return $next($request);
    }
}
