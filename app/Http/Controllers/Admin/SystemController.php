<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\SystemHealthService;
use Illuminate\View\View;

class SystemController extends Controller
{
    public function index(SystemHealthService $health): View
    {
        return view('pages.admin.system.index', [
            'title' => __('mypolka.admin.system.title'),
            'health' => $health->snapshot(),
        ]);
    }
}
