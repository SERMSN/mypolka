<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class AdvertisingController extends Controller
{
    public function index(Request $request): View
    {
        $request->user()->ensureSeller();

        return view('pages.advertising', [
            'title' => __('mypolka.meta.advertising.title'),
        ]);
    }
}
