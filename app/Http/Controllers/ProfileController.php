<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();

        return view('pages.profile', [
            'title' => __('mypolka.meta.profile.title'),
            'user' => $user,
            'seller' => $user->ensureSeller(),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $seller = $user->ensureSeller();
        $data = $request->validated();

        DB::transaction(function () use ($request, $user, $seller, $data): void {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
            ])->save();

            $seller->store_name = $data['store_name'];

            if ($request->hasFile('avatar')) {
                $this->deleteAvatar($seller);
                $seller->avatar_path = $request->file('avatar')->store('avatars', 'public');
            } elseif ($request->boolean('remove_avatar')) {
                $this->deleteAvatar($seller);
                $seller->avatar_path = null;
            }

            $seller->save();
        });

        return redirect()
            ->route('profile.edit')
            ->with('status', __('mypolka.profile.saved'));
    }

    private function deleteAvatar($seller): void
    {
        if ($seller->avatar_path) {
            Storage::disk('public')->delete($seller->avatar_path);
        }
    }
}
