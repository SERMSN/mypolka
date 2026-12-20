<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\DemoDataService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('pages.auth.signup', ['title' => __('mypolka.meta.register.title')]);
    }

    public function store(RegisterRequest $request, DemoDataService $demoData): RedirectResponse
    {
        $user = DB::transaction(function () use ($request, $demoData): User {
            $user = User::create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'password' => $request->validated('password'),
            ]);

            $seller = $user->stores()->create([
                'store_name' => $request->validated('store_name'),
                'marketplace' => $request->validated('marketplace'),
            ]);

            // Every new workspace starts with a realistic demo dataset.
            $demoData->seedForSeller($seller);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
