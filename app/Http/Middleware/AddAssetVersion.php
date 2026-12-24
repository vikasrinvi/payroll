<?php

namespace App\Http\Middleware;

use App\Support\AssetVersion;
use Closure;
use Illuminate\Http\Request;

/** Every page says which version of the app's scripts it belongs to (see App\Support\AssetVersion). */
class AddAssetVersion
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (isset($response->headers)) {
            $response->headers->set('X-Asset-Version', AssetVersion::current());
        }

        return $response;
    }
}
