<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class PricesController extends Controller
{
    public function index(Request $request): View
    {
        $request->user()->ensureSeller();

        return view('pages.prices', [
            'title' => __('mypolka.meta.prices.title'),
        ]);
    }
}
