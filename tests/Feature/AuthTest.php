<?php

use App\Models\User;
use App\Services\DemoDataService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('a seller can register with email, phone and INN without a store', function () {
    $response = $this->post('/register', [
        'email' => 'alex@example.com',
        'phone' => '+7 (999) 123-45-67',
        'inn' => '1234567890',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect(route('stores.create'))
        ->assertSessionHas('status', __('mypolka.stores.createFirst'));
    $this->assertAuthenticated();

    $user = User::where('email', 'alex@example.com')->first();

    expect($user)->not->toBeNull();
    expect($user->name)->toBe('alex');
    expect($user->phone)->toBe('79991234567');
    expect($user->inn)->toBe('1234567890');
    expect($user->stores()->count())->toBe(0);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertRedirect(route('stores.create'));
});

test('registration page asks for email, phone and INN but not name or store fields', function () {
    $this->get('/register')
        ->assertOk()
        ->assertSee('name="email"', false)
        ->assertSee('name="phone"', false)
        ->assertSee('name="inn"', false)
        ->assertSee('name="password"', false)
        ->assertSee('name="password_confirmation"', false)
        ->assertDontSee('name="name"', false)
        ->assertDontSee('name="store_name"', false)
        ->assertDontSee('name="marketplace"', false)
        ->assertDontSee('No demo data is added.');
});

test('registration validates required fields', function () {
    $this->post('/register', [
        'email' => '',
        'phone' => '',
        'inn' => '',
        'password' => 'short',
        'password_confirmation' => 'different',
    ])->assertSessionHasErrors(['email', 'phone', 'inn', 'password']);

    expect(User::count())->toBe(0);
});

test('registration rejects duplicate email, phone or INN', function (array $override, string $field) {
    User::factory()->create([
        'email' => 'taken@example.com',
        'phone' => '79990000001',
        'inn' => '1234567890',
    ]);

    $this->post('/register', array_merge([
        'email' => 'new@example.com',
        'phone' => '79990000002',
        'inn' => '1234567891',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ], $override))->assertSessionHasErrors($field);

    expect(User::count())->toBe(1);
    $this->assertGuest();
})->with([
    'duplicate email' => [['email' => 'taken@example.com'], 'email'],
    'duplicate phone' => [['phone' => '7 (999) 000-00-01'], 'phone'],
    'duplicate INN' => [['inn' => '1234567890'], 'inn'],
]);

test('users without a store are sent to store creation before opening the cabinet', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('stores.create'));
    $this->actingAs($user)->get('/profile')->assertOk();
    $this->actingAs($user)
        ->getJson('/api/orders?period=month')
        ->assertStatus(409)
        ->assertJsonPath('message', __('mypolka.stores.createFirst'));
});

test('a registered seller can sign in and out', function () {
    $user = User::factory()->create([
        'email' => 'seller@example.com',
        'password' => 'password123',
    ]);

    $seller = $user->seller()->create(['store_name' => 'Seller Store', 'marketplace' => 'wildberries', 'data_source' => 'demo']);
    app(DemoDataService::class)->seedForSeller($seller);

    $this->post('/login', [
        'identifier' => 'SELLER@example.com',
        'password' => 'password123',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);

    $this->post('/logout')->assertRedirect(route('home'));
    $this->assertGuest();
});

test('a seller can sign in with a phone number', function () {
    $user = User::factory()->create([
        'email' => 'seller@example.com',
        'phone' => '79991234567',
        'password' => 'password123',
    ]);
    $user->seller()->create(['store_name' => 'Seller Store', 'marketplace' => 'wildberries']);

    $this->post('/login', [
        'identifier' => '8 (999) 123-45-67',
        'password' => 'password123',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('invalid credentials are rejected', function () {
    $user = User::factory()->create(['email' => 'seller@example.com']);

    $this->from('/login')
        ->post('/login', [
            'identifier' => 'seller@example.com',
            'password' => 'wrong-password',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('identifier');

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
    $user->seller()->create(['store_name' => 'Reset Store', 'marketplace' => 'wildberries']);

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
        'identifier' => 'seller@example.com',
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
