<?php

namespace App\Http\Controllers;

use App\Services\Cabinet\CabinetDataService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(Request $request, CabinetDataService $data): View
    {
        $seller = $request->user()->ensureSeller();

        return view('pages.finance', [
            'title' => __('mypolka.meta.finance.title'),
            'accounts' => $data->accounts($seller),
        ]);
    }
}
