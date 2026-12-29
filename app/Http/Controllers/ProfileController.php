<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\Media\AvatarStore;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request, SubscriptionService $subscriptions): View
    {
        $user = $request->user();

        return view('pages.profile', [
            'title' => __('mypolka.meta.profile.title'),
            'user' => $user,
            'storeCount' => $user->stores()->count(),
            'subscription' => $subscriptions->current($user),
            'subscriptionStatus' => $subscriptions->status($user),
            'subscriptionDaysRemaining' => $subscriptions->daysRemaining($user),
        ]);
    }

    public function update(ProfileUpdateRequest $request, AvatarStore $avatars): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $oldAvatar = $user->avatar_path;

        DB::transaction(function () use ($request, $user, $data, $avatars): void {
            $user->fill([
                'name' => $data['name'],
            ])->save();

            if ($request->hasFile('avatar')) {
                $user->avatar_path = $avatars->store($request->file('avatar'));
            } elseif ($request->boolean('remove_avatar')) {
                $user->avatar_path = null;
            }

            $user->save();
        });

        if ($oldAvatar && $oldAvatar !== $user->avatar_path) {
            $avatars->deleteIfUnused($oldAvatar);
        }

        return redirect()
            ->route('profile.edit')
            ->with('status', __('mypolka.profile.saved'));
    }
}
