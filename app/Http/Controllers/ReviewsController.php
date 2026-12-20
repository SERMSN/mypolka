<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewsController extends Controller
{
    public function index(Request $request): View
    {
        $request->user()->ensureSeller();

        return view('pages.reviews', [
            'title' => __('mypolka.meta.reviews.title'),
        ]);
    }
}
