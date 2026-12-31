<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('pages.admin.auth.login', [
            'title' => __('mypolka.admin.login.title'),
        ]);
    }

    public function store(AdminLoginRequest $request, AdminAuditLogger $audit): RedirectResponse
    {
        $request->authenticate();

        $admin = Auth::guard('admin')->user();
        $admin->forceFill(['last_login_at' => now()])->save();

        $audit->log($admin, 'admin.login', $admin, [
            'email' => $admin->email,
        ], null, $request);

        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request, AdminAuditLogger $audit): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();

        if ($admin !== null) {
            $audit->log($admin, 'admin.logout', $admin, [], null, $request);
        }

        Auth::guard('admin')->logout();
        if ($request->session()->has('admin_impersonation')) {
            Auth::guard('web')->logout();
            $request->session()->forget('admin_impersonation');
        }

        $request->session()->regenerateToken();

        return redirect()
            ->route('admin.login')
            ->with('status', __('mypolka.admin.login.loggedOut'));
    }
}
