<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductsController extends Controller
{
    public function index(Request $request): View
    {
        $request->user()->ensureSeller();
        $activeStore = $request->user()->activeStore();

        return view('pages.products', [
            'title' => __('mypolka.meta.products.title'),
            'activeStore' => $activeStore,
            'canEditCosts' => $activeStore !== null,
        ]);
    }
}
