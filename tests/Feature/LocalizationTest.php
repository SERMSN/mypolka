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
        ->assertSee('Email или телефон')
        ->assertSee('Забыли пароль?')
        ->assertSee('Впервые в myPolka?');

    $this->withSession(['locale' => 'ru'])->get('/register')
        ->assertOk()
        ->assertSee('Мобильный телефон')
        ->assertSee('ИНН')
        ->assertSee('Демо-данные не добавляются.')
        ->assertDontSee('Имя и фамилия')
        ->assertDontSee('Название магазина')
        ->assertDontSee('Маркетплейс');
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
        ->assertDontSee('Демо-данные')
        ->assertDontSee('Настроить магазин')
        ->assertSee('Все')
        ->assertSee('1 месяц')
        ->assertSee('Маркетплейс')
        ->assertSee('Товары')
        ->assertSee('Остатки')
        ->assertSee('Финансы')
        ->assertSee('Настройки магазинов')
        ->assertDontSee('Поддержка')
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

test('the advertising, prices, reviews and alerts sections are localized in Russian', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Магазин']);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/advertising')
        ->assertOk()
        ->assertSee('<title>Реклама · myPolka</title>', false)
        ->assertSee('Расход кампаний, выручка с рекламы и ДРР за выбранный период.')
        ->assertSee('Топ кампаний по расходу')
        ->assertSee('Кампания')
        ->assertSee('Расход')
        ->assertSee('Все статусы')
        ->assertSee('Все типы')
        ->assertSee('Детали кампании')
        ->assertSee('Дневной бюджет');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/prices')
        ->assertOk()
        ->assertSee('<title>Цены · myPolka</title>', false)
        ->assertSee('Текущие цены, изменения и история по маркетплейсам.')
        ->assertSee('Товар')
        ->assertSee('Цена')
        ->assertSee('Изменение')
        ->assertSee('Мин.')
        ->assertSee('Макс.')
        ->assertSee('Обновлено')
        ->assertSee('История цены')
        ->assertSee('Текущая цена')
        ->assertSee('Последние цены')
        ->assertSee('Цены не найдены');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/reviews')
        ->assertOk()
        ->assertSee('<title>Отзывы · myPolka</title>', false)
        ->assertSee('Оценки, ответы и обратная связь покупателей.')
        ->assertSee('Распределение оценок')
        ->assertSee('Все оценки')
        ->assertSee('Все ответы')
        ->assertSee('Ответить')
        ->assertSee('Ответ на отзыв')
        ->assertSee('Ваш ответ')
        ->assertSee('Отзывы не найдены');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/alerts')
        ->assertOk()
        ->assertSee('<title>Алерты · myPolka</title>', false)
        ->assertSee('Операционные сигналы, которым нужно ваше внимание.')
        ->assertSee('Важность')
        ->assertSee('Событие')
        ->assertSee('Создан')
        ->assertSee('Все уровни')
        ->assertSee('Все типы')
        ->assertSee('Все статусы')
        ->assertSee('Решить алерт')
        ->assertSee('Алерты не найдены');
});

test('the stores section is localized in Russian', function () {
    $user = User::factory()->create();
    $store = $user->stores()->create(['store_name' => 'Магазин', 'marketplace' => 'ozon']);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/stores')
        ->assertOk()
        ->assertSee('<title>Магазины · myPolka</title>', false)
        ->assertSee('Управляйте магазинами аккаунта.')
        ->assertSee('Создать магазин')
        ->assertSee('Магазинов: 1')
        ->assertSee('Настройки')
        ->assertSee('Открыть');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get(route('stores.edit', $store))
        ->assertOk()
        ->assertSee('Подключение по API')
        ->assertSee('API-ключ')
        ->assertSee('Client ID')
        ->assertDontSee('Все маркетплейсы');
});

test('validation and authentication errors are localized in Russian', function () {
    $this->withSession(['locale' => 'ru'])
        ->from('/register')
        ->post('/register', [])
        ->assertSessionHasErrors([
            'email' => 'Поле Адрес электронной почты обязательно.',
            'phone' => 'Поле Телефон обязательно.',
            'inn' => 'Поле ИНН обязательно.',
        ]);

    $this->withSession(['locale' => 'ru'])
        ->from('/login')
        ->post('/login', ['identifier' => 'unknown@example.com', 'password' => 'wrong'])
        ->assertSessionHasErrors(['identifier' => 'Неверное имя пользователя или пароль.']);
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
        ->assertSee('Email задаётся при регистрации и не может быть изменён.')
        ->assertSee('ИНН')
        ->assertSee('Фото профиля')
        ->assertSee('Аккаунт с')
        ->assertSee('Магазины')
        ->assertSee('Сохранить изменения')
        ->assertSee('Владелец');
});

test('the stage 3 tools are localized in Russian', function () {
    $user = User::factory()->create(['name' => 'Иван']);
    $user->seller()->create(['store_name' => 'Магазин']);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Инструменты')
        ->assertSee('Юнит-экономика')
        ->assertSee('Карточки товаров')
        ->assertSee('Отчёты');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/unit-economics')
        ->assertOk()
        ->assertSee('<title>Юнит-экономика · myPolka</title>', false)
        ->assertSee('Из чего состоит цена')
        ->assertSee('Потенциал роста')
        ->assertSee('Расходы')
        ->assertSee('Расчёт');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/product-cards')
        ->assertOk()
        ->assertSee('<title>Карточки товаров · myPolka</title>', false)
        ->assertSee('Заполненность')
        ->assertSee('Контент-рейтинг')
        ->assertSee('Все рейтинги')
        ->assertSee('Все поля')
        ->assertSee('Разбор');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get('/reports')
        ->assertOk()
        ->assertSee('<title>Отчёты · myPolka</title>', false)
        ->assertSee('Скачайте данные по заказам')
        ->assertSee('Выгрузки используют выбранный период')
        ->assertSee('CSV')
        ->assertSee('XLSX');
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
