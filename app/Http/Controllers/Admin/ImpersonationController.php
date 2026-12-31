<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function start(Request $request, User $user, AdminAuditLogger $audit): RedirectResponse
    {
        if ($request->session()->has('admin_impersonation')) {
            return back()->with('error', __('mypolka.admin.impersonation.alreadyActive'));
        }

        if ($user->isBlocked()) {
            return back()->with('error', __('mypolka.admin.impersonation.blockedUser'));
        }

        $previousUserId = Auth::guard('web')->id();
        $admin = $request->user('admin');

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('admin_impersonation', [
            'admin_id' => $admin?->id,
            'user_id' => $user->id,
            'previous_user_id' => $previousUserId,
        ]);
        $audit->log($admin, 'admin.users.impersonate', $user, [
            'user_id' => $user->id,
            'previous_user_id' => $previousUserId,
        ], null, $request);

        return redirect()
            ->route('dashboard')
            ->with('status', __('mypolka.admin.impersonation.started', ['name' => $user->name]));
    }

    public function stop(Request $request, AdminAuditLogger $audit): RedirectResponse
    {
        $impersonation = $request->session()->get('admin_impersonation');

        if (! is_array($impersonation)) {
            return redirect()
                ->route('admin.dashboard')
                ->with('error', __('mypolka.admin.impersonation.notActive'));
        }

        $admin = $request->user('admin');
        $user = User::query()->find($impersonation['user_id'] ?? null);
        $previousUser = User::query()->find($impersonation['previous_user_id'] ?? null);

        Auth::guard('web')->logout();
        $request->session()->forget('admin_impersonation');

        if ($previousUser !== null && ! $previousUser->isBlocked()) {
            Auth::guard('web')->login($previousUser);
        }

        $request->session()->regenerate();
        $audit->log($admin, 'admin.users.impersonate_stop', $user, [
            'user_id' => $user?->id,
            'previous_user_id' => $previousUser?->id,
        ], null, $request);

        if ($user !== null) {
            return redirect()
                ->route('admin.users.show', $user)
                ->with('status', __('mypolka.admin.impersonation.stopped'));
        }

        return redirect()
            ->route('admin.dashboard')
            ->with('status', __('mypolka.admin.impersonation.stopped'));
    }
}
