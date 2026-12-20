<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStoreExists
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->stores()->exists()) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => __('mypolka.stores.createFirst'),
            ], 409);
        }

        return redirect()
            ->route('stores.create')
            ->with('status', __('mypolka.stores.createFirst'));
    }
}
