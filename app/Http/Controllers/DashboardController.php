<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $seller = $request->user()->ensureSeller();

        return view('pages.dashboard', [
            'title' => __('mypolka.meta.dashboard.title'),
            'seller' => $seller,
        ]);
    }
}
