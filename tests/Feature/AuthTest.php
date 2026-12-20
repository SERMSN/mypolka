<?php

use App\Models\User;
use App\Services\DemoDataService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('a seller can register and gets a workspace with demo data', function () {
    $response = $this->post('/register', [
        'name' => 'Alex Morgan',
        'store_name' => 'Nordic Home',
        'marketplace' => 'wildberries',
        'email' => 'alex@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticated();

    $user = User::where('email', 'alex@example.com')->first();

    expect($user)->not->toBeNull();
    expect($user->name)->toBe('Alex Morgan');
    expect($user->seller)->not->toBeNull();
    expect($user->seller->store_name)->toBe('Nordic Home');
    expect($user->seller->marketplace)->toBe('wildberries');
    expect($user->seller->orders()->count())->toBeGreaterThan(0);
    expect($user->seller->orders()->with('items')->first()->items)->not->toBeEmpty();
});

test('registration validates required fields and unique email', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->post('/register', [
        'name' => '',
        'store_name' => '',
        'marketplace' => '',
        'email' => 'taken@example.com',
        'password' => 'short',
        'password_confirmation' => 'different',
    ])->assertSessionHasErrors(['name', 'store_name', 'marketplace', 'email', 'password']);

    expect(User::count())->toBe(1);
});

test('registration requires one marketplace for the first store', function () {
    $this->get('/register')
        ->assertOk()
        ->assertSee('name="marketplace"', false)
        ->assertDontSee('All marketplaces');
});

test('a registered seller can sign in and out', function () {
    $user = User::factory()->create([
        'email' => 'seller@example.com',
        'password' => 'password123',
    ]);

    $seller = $user->seller()->create(['store_name' => 'Seller Store', 'marketplace' => 'wildberries']);
    app(DemoDataService::class)->seedForSeller($seller);

    $this->post('/login', [
        'email' => 'SELLER@example.com',
        'password' => 'password123',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);

    $this->post('/logout')->assertRedirect(route('home'));
    $this->assertGuest();
});

test('invalid credentials are rejected', function () {
    $user = User::factory()->create(['email' => 'seller@example.com']);

    $this->from('/login')
        ->post('/login', [
            'email' => 'seller@example.com',
            'password' => 'wrong-password',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('a password reset link can be requested', function () {
    $user = User::factory()->create(['email' => 'seller@example.com']);

    $this->from('/forgot-password')
        ->post('/forgot-password', ['email' => 'seller@example.com'])
        ->assertRedirect('/forgot-password')
        ->assertSessionHas('status');

    $this->assertDatabaseHas('password_reset_tokens', [
        'email' => 'seller@example.com',
    ]);
});

test('a seller can reset their password with the emailed token', function () {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'seller@example.com',
        'password' => 'password123',
    ]);

    $this->post('/forgot-password', ['email' => 'seller@example.com']);

    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    expect($token)->not->toBeNull();

    $this->post('/reset-password', [
        'token' => $token,
        'email' => 'seller@example.com',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertRedirect(route('login'));

    $this->post('/login', [
        'email' => 'seller@example.com',
        'password' => 'new-password-123',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('the reset password form renders all required fields', function () {
    $user = User::factory()->create(['email' => 'seller@example.com']);
    $token = Password::createToken($user);

    $this->get(route('password.reset', [
        'token' => $token,
        'email' => $user->email,
    ]))
        ->assertOk()
        ->assertSee('Choose a new password')
        ->assertSee('name="token"', false)
        ->assertSee('name="email"', false)
        ->assertSee('name="password"', false)
        ->assertSee('name="password_confirmation"', false);
});
