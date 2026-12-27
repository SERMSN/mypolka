<?php

test('guests can view the landing page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Marketplace analytics for sellers')
        ->assertSee('Every marketplace.')
        ->assertSee('Create free account');
});

test('the landing presents the Index hero without demo messaging', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('One clear picture.')
        ->assertSee('No credit card')
        ->assertSee('Three steps to clarity')
        ->assertDontSee('Demo data')
        ->assertDontSee('View demo');
});

test('the landing uses theme-matched screenshots, a visible language switch and a generic sync story', function () {
    $response = $this->get('/');

    $response
        ->assertOk()
        ->assertSee('landing-index', false)
        ->assertSee('index-chapter__image--light', false)
        ->assertSee('index-chapter__image--dark', false)
        ->assertSee('assets/images/landing/orders-light.png', false)
        ->assertSee('assets/images/landing/orders-dark.png', false)
        ->assertSee('assets/images/landing/products-light.png', false)
        ->assertSee('assets/images/landing/products-dark.png', false)
        ->assertSee('assets/images/landing/finance-light.png', false)
        ->assertSee('assets/images/landing/finance-dark.png', false)
        ->assertSee('data-accent-picker', false)
        ->assertSee('data-accent-option="brand"', false)
        ->assertSee('data-accent-option="green"', false)
        ->assertSee('data-accent-option="blue"', false)
        ->assertSee('data-accent-option="purple"', false)
        ->assertSee('data-accent-option="red"', false)
        ->assertSee(route('locale.switch', ['locale' => 'ru']), false)
        ->assertSee('Sync across marketplaces')
        ->assertDontSee('Ozon API')
        ->assertDontSee('FBS')
        ->assertDontSee('FBO')
        ->assertDontSee('accent-picker__chev', false);
});

test('guests can open the authentication pages', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Sign in to myPolka')
        ->assertSee('name="identifier"', false)
        ->assertSee('name="password"', false);

    $this->get('/register')
        ->assertOk()
        ->assertSee('Create your seller account')
        ->assertSee('name="email"', false)
        ->assertSee('name="phone"', false)
        ->assertSee('name="inn"', false)
        ->assertDontSee('name="store_name"', false)
        ->assertDontSee('name="marketplace"', false)
        ->assertSee('name="password_confirmation"', false);

    $this->get('/forgot-password')
        ->assertOk()
        ->assertSee('Reset your password')
        ->assertSee('name="email"', false);
});

test('guests are redirected from the seller workspace', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->get('/orders')->assertRedirect(route('login'));
    $this->get('/profile')->assertRedirect(route('login'));
});
