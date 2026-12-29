<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('pages.auth.signup', ['title' => __('mypolka.meta.register.title')]);
    }

    public function store(RegisterRequest $request, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validated();
        $user = DB::transaction(function () use ($data, $subscriptions): User {
            $user = User::create([
                'name' => Str::before($data['email'], '@'),
                'email' => $data['email'],
                'phone' => $data['phone'],
                'inn' => $data['inn'],
                'password' => $data['password'],
            ]);

            $subscriptions->startTrial($user);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()
            ->route('stores.create')
            ->with('status', __('mypolka.stores.createFirst'));
    }
}
