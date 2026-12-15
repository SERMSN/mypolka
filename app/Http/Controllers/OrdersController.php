<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class OrdersController extends Controller
{
    public function index(Request $request): View
    {
        $request->user()->ensureSeller();

        return view('pages.orders', [
            'title' => __('mypolka.meta.orders.title'),
        ]);
    }
}
