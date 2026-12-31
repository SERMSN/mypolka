<?php

use App\Models\User;
use App\Support\PhoneNumber;

test('registration renders the phone country selector and a single phone field', function () {
    $this->get('/register')
        ->assertOk()
        ->assertSee('name="phone"', false)
        ->assertSee('value="RU"', false)
        ->assertSee('phoneInput(', false);
});

test('sign in keeps one identifier field that also accepts a phone number', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('name="identifier"', false)
        ->assertDontSee('name="phone"', false)
        ->assertSee('value="RU"', false)
        ->assertSee('phoneInput(', false);
});

test('registration accepts a phone number with a non-Russian country code', function () {
    $this->post('/register', [
        'email' => 'belarus@example.com',
        'phone' => '+375 (29) 123-45-67',
        'inn' => '123456789012',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect(route('stores.create'));

    expect(User::query()->where('email', 'belarus@example.com')->value('phone'))
        ->toBe('375291234567');
});

test('the profile renders the saved phone through the phone component', function () {
    $user = User::factory()->create(['phone' => '79990000001']);

    $this->actingAs($user)
        ->get('/profile')
        ->assertOk()
        ->assertSee('name="phone"', false)
        ->assertSee('value="+7 999 000-00-01"', false)
        ->assertDontSee('x-ui.input-group.input', false);
});

test('saved phone numbers are formatted for the supported country codes', function () {
    expect(PhoneNumber::format('79990000001'))->toBe('+7 999 000-00-01')
        ->and(PhoneNumber::format('375291234567'))->toBe('+375 29 123-45-67')
        ->and(PhoneNumber::format('380501234567'))->toBe('+380 50 123-45-67');
});
