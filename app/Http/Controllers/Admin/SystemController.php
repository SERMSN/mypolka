<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\SystemHealthService;
use App\Services\Cache\CacheUsageService;
use Illuminate\View\View;

class SystemController extends Controller
{
    public function index(SystemHealthService $health, CacheUsageService $cache): View
    {
        return view('pages.admin.system.index', [
            'title' => __('mypolka.admin.system.title'),
            'health' => $health->snapshot(),
            'cacheUsage' => $cache->snapshot(),
        ]);
    }
}
