<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class AlertsController extends Controller
{
    public function index(Request $request): View
    {
        $request->user()->ensureSeller();

        return view('pages.alerts', [
            'title' => __('mypolka.meta.alerts.title'),
        ]);
    }
}
