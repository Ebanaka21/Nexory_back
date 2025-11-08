<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class ClientToken
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->header('X-Client-Token') !== env('CLIENT_TOKEN')) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        return $next($request);
    }
}
