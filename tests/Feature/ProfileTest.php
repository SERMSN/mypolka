<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('a user can update their profile details and INN while email stays read-only', function () {
    $user = User::factory()->create([
        'name' => 'Old Name',
        'email' => 'old@example.com',
        'phone' => '79990000001',
    ]);
    $seller = $user->seller()->create(['store_name' => 'Old Store']);

    $this->actingAs($user)
        ->get('/profile')
        ->assertOk()
        ->assertSee('name="name"', false)
        ->assertSee('name="email"', false)
        ->assertSee('aria-readonly="true"', false)
        ->assertSee('Email is set at registration and cannot be changed.')
        ->assertSee('name="phone"', false)
        ->assertSee('name="inn"', false)
        ->assertSee('name="avatar"', false)
        ->assertDontSee('name="store_name"', false)
        ->assertDontSee('Store details');

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => 'New Name',
            'email' => 'new@example.com',
            'phone' => '8 (999) 000-00-02',
            'inn' => '1234567890',
        ])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('status');

    expect($user->fresh()->name)->toBe('New Name')
        ->and($user->fresh()->email)->toBe('old@example.com')
        ->and($user->fresh()->phone)->toBe('79990000002')
        ->and($user->fresh()->inn)->toBe('1234567890')
        ->and($seller->fresh()->store_name)->toBe('Old Store');
});

test('profile INN validation accepts only 10 or 12 digits', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Store']);

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'inn' => '12345',
        ])
        ->assertSessionHasErrors('inn');

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'inn' => '123456789012',
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->inn)->toBe('123456789012');
});

test('profile phone and INN stay unique across accounts', function () {
    User::factory()->create([
        'phone' => '79990000001',
        'inn' => '1234567890',
    ]);
    $user = User::factory()->create([
        'phone' => '79990000002',
        'inn' => '1234567891',
    ]);
    $user->seller()->create(['store_name' => 'Store']);

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => $user->name,
            'phone' => '79990000001',
        ])
        ->assertSessionHasErrors('phone');

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => $user->name,
            'inn' => '1234567890',
        ])
        ->assertSessionHasErrors('inn');
});

test('a user can upload and remove a profile avatar', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Store']);

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $avatar = UploadedFile::fake()->createWithContent('avatar.png', $png);

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $avatar,
        ])
        ->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->avatar_path)->not->toBeNull();
    Storage::disk('public')->assertExists($user->avatar_path);

    $this->actingAs($user)
        ->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'remove_avatar' => '1',
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($user->avatar_path);
});
