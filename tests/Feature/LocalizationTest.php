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
        ->assertSee('Одна ясная картина.')
        ->assertSee('Создать аккаунт бесплатно')
        ->assertSee('Без банковской карты')
        ->assertDontSee('Посмотреть демо')
        ->assertDontSee('Демо-данные');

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
        ->assertSee('Выручка')
        ->assertSee('Чистая прибыль')
        ->assertSee('к предыдущему периоду')
        ->assertSee('Что изменилось')
        ->assertSee('Реклама')
        ->assertSee('ABC-анализ')
        ->assertSee('Топ товаров по выручке')
        ->assertSee('Структура выручки')
        ->assertSee('Магазины')
        ->assertSee('Все')
        ->assertSee('1 месяц')
        ->assertSee('Маркетплейс')
        ->assertSee('Товары')
        ->assertSee('Остатки')
        ->assertSee('Финансы')
        ->assertSee('<title>Обзор · myPolka</title>', false)
        ->assertSee('<html lang="ru"', false);
});

test('the products, stocks and finance sections are localized in Russian', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Магазин']);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/products')
        ->assertOk()
        ->assertSee('<title>Товары · myPolka</title>', false)
        ->assertSee('Каталог, цены, остатки и продажи по маркетплейсам.')
        ->assertSee('x-data="cabinetInsights(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('Статус')
        ->assertSee('Цена')
        ->assertSee('Все статусы');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/stocks')
        ->assertOk()
        ->assertSee('<title>Остатки · myPolka</title>', false)
        ->assertSee('Остатки на складах, скорость продаж и ожидаемые поставки.')
        ->assertSee('Склад')
        ->assertSee('Доступно')
        ->assertSee('Все склады')
        ->assertSee('Ozon · Хоругвино');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/finance')
        ->assertOk()
        ->assertSee('<title>Финансы · myPolka</title>', false)
        ->assertSee('Движение денег, комиссии и выплаты.')
        ->assertSee('Операция')
        ->assertSee('Сумма')
        ->assertSee('Документ')
        ->assertSee('Все типы')
        ->assertSee('Все магазины');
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
        ->assertSee('Все заказы с учётом выбранного фильтра.')
        ->assertSee('Все')
        ->assertSee('1 месяц')
        ->assertSee('Записей на странице')
        ->assertSee('Статус')
        ->assertSee('Маркетплейс');
});
