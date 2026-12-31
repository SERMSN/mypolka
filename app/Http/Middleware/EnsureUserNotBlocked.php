<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserNotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user !== null && $user->blocked_at !== null) {
            Auth::guard('web')->logout();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->with('error', __('mypolka.auth.blocked'));
        }

        return $next($request);
    }
}
