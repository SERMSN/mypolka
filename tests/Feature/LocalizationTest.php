<?php

use App\Models\User;

test('English is the default locale and both supported locales are configured', function () {
    expect(config('app.available_locales'))->toBe(['en', 'ru']);
    expect(app()->getLocale())->toBe('en');

    $this->get('/')
        ->assertOk()
        ->assertSee('Every marketplace.')
        ->assertSee('<html lang="en"', false)
        ->assertSee(route('locale.switch', ['locale' => 'ru']), false);
});

test('the locale switch stores the choice in the session and cookie', function () {
    $this->from('/login')
        ->get('/locale/ru')
        ->assertRedirect('/login')
        ->assertSessionHas('locale', 'ru')
        ->assertCookie('locale', 'ru');

    $this->get('/login')
        ->assertOk()
        ->assertSee('Вход в myPolka')
        ->assertSee('<html lang="ru"', false);
});

test('the locale cookie is used when the session has no locale', function () {
    $this->withCookie('locale', 'ru')
        ->get('/')
        ->assertOk()
        ->assertSee('Все маркетплейсы.')
        ->assertSee('Создать аккаунт бесплатно')
        ->assertSee('<html lang="ru"', false);
});

test('unsupported locales are rejected and invalid cookie values fall back', function () {
    $this->get('/locale/de')->assertNotFound();

    $this->withCookie('locale', 'de')
        ->get('/')
        ->assertOk()
        ->assertSee('Every marketplace.')
        ->assertSee('<html lang="en"', false);
});

test('the landing and authentication pages are available in Russian', function () {
    $this->withSession(['locale' => 'ru'])->get('/')
        ->assertOk()
        ->assertSee('Аналитика маркетплейсов для продавцов')
        ->assertSee('Все маркетплейсы.')
        ->assertSee('Создать аккаунт бесплатно');

    $this->withSession(['locale' => 'ru'])->get('/login')
        ->assertOk()
        ->assertSee('Вход в myPolka')
        ->assertSee('Забыли пароль?')
        ->assertSee('Впервые в myPolka?');
});

test('the seller dashboard is localized in Russian', function () {
    $user = User::factory()->create(['name' => 'Иван']);
    $user->seller()->create(['store_name' => 'Магазин']);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('С возвращением, Иван')
        ->assertSee('Заказы за 30 дней')
        ->assertSee('Последние 10 заказов по всем маркетплейсам.')
        ->assertSee('Статус')
        ->assertSee('Маркетплейс')
        ->assertSee('<title>Дашборд · myPolka</title>', false)
        ->assertSee('<html lang="ru"', false);
});

test('validation and authentication errors are localized in Russian', function () {
    $this->withSession(['locale' => 'ru'])
        ->from('/register')
        ->post('/register', [])
        ->assertSessionHasErrors([
            'name' => 'Поле Имя и фамилия обязательно.',
            'email' => 'Поле Адрес электронной почты обязательно.',
        ]);

    $this->withSession(['locale' => 'ru'])
        ->from('/login')
        ->post('/login', ['email' => 'unknown@example.com', 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => 'Неверное имя пользователя или пароль.']);
});

test('the profile page is localized in Russian', function () {
    $user = User::factory()->create(['name' => 'Иван']);
    $user->seller()->create(['store_name' => 'Магазин']);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/profile')
        ->assertOk()
        ->assertSee('Профиль')
        ->assertSee('Данные аккаунта')
        ->assertSee('Данные магазина')
        ->assertSee('Сохранить изменения')
        ->assertSee('Продавец с')
        ->assertSee('Владелец');
});

test('the orders section is localized in Russian', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Магазин']);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/orders')
        ->assertOk()
        ->assertSee('<title>Заказы · myPolka</title>', false)
        ->assertSee('Все заказы по всем маркетплейсам.')
        ->assertSee('Записей на странице')
        ->assertSee('Статус')
        ->assertSee('Маркетплейс');
});
