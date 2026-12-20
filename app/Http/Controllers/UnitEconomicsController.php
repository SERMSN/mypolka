<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class UnitEconomicsController extends Controller
{
    public function index(Request $request): View
    {
        $request->user()->ensureSeller();

        return view('pages.unit-economics', [
            'title' => __('mypolka.meta.unitEconomics.title'),
        ]);
    }
}
