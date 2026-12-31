<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AdminAuthenticate
{
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        $guard = Auth::guard('admin');

        if (! $guard->check()) {
            return redirect()->guest(route('admin.login'));
        }

        $admin = $guard->user();

        if (! $admin || ! $admin->is_active) {
            $guard->logout();
            $request->session()->regenerateToken();

            return redirect()
                ->route('admin.login')
                ->with('error', __('mypolka.admin.login.inactive'));
        }

        if ($permission !== null && ! $admin->hasPermission($permission)) {
            abort(403);
        }

        return $next($request);
    }
}
