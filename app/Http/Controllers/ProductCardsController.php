<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductCardsController extends Controller
{
    public function index(Request $request): View
    {
        $request->user()->ensureSeller();

        return view('pages.product-cards', [
            'title' => __('mypolka.meta.productCards.title'),
        ]);
    }
}
