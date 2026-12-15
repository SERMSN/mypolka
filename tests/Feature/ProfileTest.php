<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('a seller can update their profile and store details', function () {
    $user = User::factory()->create([
        'name' => 'Old Name',
        'email' => 'old@example.com',
    ]);
    $seller = $user->seller()->create(['store_name' => 'Old Store']);

    $this->actingAs($user)
        ->get('/profile')
        ->assertOk()
        ->assertSee('name="name"', false)
        ->assertSee('name="email"', false)
        ->assertSee('name="store_name"', false)
        ->assertSee('name="avatar"', false);

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => 'New Name',
            'email' => 'new@example.com',
            'store_name' => 'New Store',
        ])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('status');

    expect($user->fresh()->name)->toBe('New Name');
    expect($user->fresh()->email)->toBe('new@example.com');
    expect($seller->fresh()->store_name)->toBe('New Store');
});

test('profile validation rejects another user email', function () {
    $first = User::factory()->create(['email' => 'first@example.com']);
    $second = User::factory()->create(['email' => 'second@example.com']);
    $second->seller()->create(['store_name' => 'Second Store']);

    $this->actingAs($second)
        ->patch('/profile', [
            'name' => $second->name,
            'email' => $first->email,
            'store_name' => 'Second Store',
        ])
        ->assertSessionHasErrors('email');
});

test('a seller can upload and remove a store avatar', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $seller = $user->seller()->create(['store_name' => 'Store']);

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $avatar = UploadedFile::fake()->createWithContent('avatar.png', $png);

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'store_name' => 'Store',
            'avatar' => $avatar,
        ])
        ->assertSessionHasNoErrors();

    $seller->refresh();

    expect($seller->avatar_path)->not->toBeNull();
    Storage::disk('public')->assertExists($seller->avatar_path);

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'store_name' => 'Store',
            'remove_avatar' => '1',
        ])
        ->assertSessionHasNoErrors();

    expect($seller->fresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($seller->avatar_path);
});
