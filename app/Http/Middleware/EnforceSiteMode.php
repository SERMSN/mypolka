<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSiteMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('maintenance.enabled', false)) {
            return $next($request);
        }

        if ($this->shouldBypass($request)) {
            return $next($request);
        }

        $mode = config('maintenance.mode', 'maintenance');

        if ($mode === 'coming_soon') {
            return response()->view('pages.site-mode.coming-soon', [
                'title' => __('mypolka.meta.siteMode.comingSoon.title'),
                'metaTitle' => __('mypolka.meta.siteMode.comingSoon.title'),
                'metaDescription' => __('mypolka.site_mode.coming_soon.message'),
            ]);
        }

        return response()->view('pages.site-mode.maintenance', [
            'title' => __('mypolka.meta.siteMode.maintenance.title'),
            'metaTitle' => __('mypolka.meta.siteMode.maintenance.title'),
            'metaDescription' => __('mypolka.site_mode.maintenance.message'),
        ], 503);
    }

    private function shouldBypass(Request $request): bool
    {
        if ($request->is('admin', 'admin/*', 'up', 'locale/*')) {
            return true;
        }

        return Auth::guard('admin')->check();
    }
}
