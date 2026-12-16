<?php

namespace App\Http\Controllers;

use App\Services\Cabinet\CabinetDataService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StocksController extends Controller
{
    public function index(Request $request, CabinetDataService $data): View
    {
        $seller = $request->user()->ensureSeller();

        return view('pages.stocks', [
            'title' => __('mypolka.meta.stocks.title'),
            'warehouses' => $data->warehouses($seller),
        ]);
    }
}
