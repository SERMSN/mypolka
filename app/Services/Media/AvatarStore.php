<?php

namespace App\Services\Media;

use App\Models\Seller;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Stores account/store avatars and removes files only when no record still uses them.
 */
class AvatarStore
{
    public function store(UploadedFile $file): string
    {
        return $file->store('avatars', 'public');
    }

    public function deleteIfUnused(?string $path): void
    {
        if (! $path) {
            return;
        }

        $inUse = User::query()->where('avatar_path', $path)->exists()
            || Seller::query()->where('avatar_path', $path)->exists();

        if (! $inUse) {
            Storage::disk('public')->delete($path);
        }
    }
}
