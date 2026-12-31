<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has('locale') && ! $request->cookie('locale')) {
            $locale = (string) config('admin.default_locale', 'ru');
            $available = config('app.available_locales', ['ru', 'en']);

            if (in_array($locale, $available, true)) {
                app()->setLocale($locale);
                Carbon::setLocale($locale);
                CarbonImmutable::setLocale($locale);
            }
        }

        return $next($request);
    }
}
