# Техническое задание: интеграция Wildberries API в myPolka

- **Статус:** Stage 5 — подключение WB в приложении
- **Версия:** 0.1
- **Дата:** 01.01.2027
- **Этап:** Stage 5
- **Связанные документы:** [README.md](../README.md), [ROADMAP.md](../ROADMAP.md), [AGENTS.md](../AGENTS.md), [mock-wb/README.md](../mock-wb/README.md)
- **Источники:** [Wildberries API](https://dev.wildberries.ru/), локальный mock-wb (Stage 4) и официальные OpenAPI-схемы в `.wb-api/`

## 1. Назначение

Документ описывает подключение myPolka к Wildberries API и замену пустого/демонстрационного
источника реальными данными WB для магазинов с `marketplace = wildberries` и `data_source = wb`.

После внедрения WB-магазин должен работать в существующих разделах кабинета:

- дашборд и KPI;
- заказы;
- товары;
- остатки;
- финансы;
- реклама;
- цены;
- отзывы;
- алерты;
- юнит-экономика;
- карточки товаров;
- отчёты;
- настройки магазина и операции синхронизации.

Демо- и Ozon-магазины при этом не должны изменить поведение.

## 2. Подключение

- Магазин создаётся с `marketplace = wildberries`.
- Для WB используется только API-токен (JWT), без Client ID.
- `data_source` нового WB-магазина — `wb`.
- Проверка подключения:
  - `GET /ping` на common API;
  - `GET /api/v1/seller-info` на common API.
- После проверки сохраняются:
  - имя продавца из `seller-info` в `store_name`/`ozon_company_name`;
  - `connection_status`, ошибка и время проверки;
  - срок действия токена из JWT `exp`;
  - категории токена из битовой маски `s` (content, analytics, prices, marketplace,
    statistics, promotion, questions, returns, finance и др.);
  - дата проверки и `reviews_unavailable = false`.
- Для WB сообщения о подключении, синхронизации и операциях используют API-нейтральные
  формулировки. Специальные поля Ozon (Client ID, Performance) для WB не требуются.
- Токен и его категории доступны в карточке магазина; ответы на отзывы доступны только при
  наличии категории `questions`.

## 3. Конфигурация

`config/wb.php` содержит:

- `base_urls` для common, content, prices, marketplace, analytics, finance, returns,
  promotion, feedbacks и statistics API;
- `timeout` / `connect_timeout`;
- `sync.types`: `catalog`, `prices`, `stocks`, `orders`, `returns`, `finance`,
  `advertising`, `reviews`, `ratings`;
- частоты, lookback-окна, ретраи и период сверки;
- интервал сверки и параметры ретраев.

В локальной среде `.env` направляет каждый WB API на mock-wb:

```dotenv
WB_COMMON_API_URL=http://common-api.wb-mock.test:8090
WB_CONTENT_API_URL=http://content-api.wb-mock.test:8090
WB_PRICES_API_URL=http://discounts-prices-api.wb-mock.test:8090
WB_MARKETPLACE_API_URL=http://marketplace-api.wb-mock.test:8090
WB_ANALYTICS_API_URL=http://seller-analytics-api.wb-mock.test:8090
WB_FINANCE_API_URL=http://finance-api.wb-mock.test:8090
WB_RETURNS_API_URL=http://returns-api.wb-mock.test:8090
WB_PROMOTION_API_URL=http://advert-api.wb-mock.test:8090
WB_FEEDBACKS_API_URL=http://feedbacks-api.wb-mock.test:8090
WB_STATISTICS_API_URL=http://statistics-api.wb-mock.test:8090
```

В production используются стандартные домены Wildberries. Токен передаётся в заголовке
`Authorization` в исходном виде (без префикса `Bearer`).

## 4. Синхронизация

Запуск:

- очередь и `sync_runs`/`sync_errors`;
- `RunWbSync` с блокировкой на магазин;
- команда расписания `wb:sync-dispatch` (каждую минуту);
- ручной запуск каталога `wb:sync-catalog`;
- ручной, начальный, инкрементальный и reconciliation-режимы;
- защита от параллельного запуска для магазина;
- ошибки классифицируются через `SyncErrorCategory`.

Типы синхронизации:

| Тип | Данные |
|---|---|
| `catalog` | карточки WB, цены, бренды, категории, контент |
| `prices` | цены и снимки цен |
| `stocks` | остатки FBO и FBS, снимки по складам |
| `orders` | order-feed и FBS-сборочные задания |
| `returns` | заявки покупателей на возврат |
| `finance` | отчёты реализации, детализации, начисления и баланс |
| `advertising` | кампании, бюджеты и плоская статистика |
| `reviews` | отзывы, ответы и счётчики |
| `ratings` | item-rating: рейтинги карточек и продавца |

## 5. Маппинг данных

- Товар WB: `products.external_product_id = nmId`, `products.sku = nmId`,
  `products.offer_id = vendorCode`, `marketplace = wildberries`.
- Заказы: одна строка на `srid`; `order_number = srid`; позиции с `sku = nmId`;
  статусы `created -> processing`, `buyout -> delivered`, `cancel -> cancelled`,
  `return`/`returnDefective -> returned`.
- Возвраты: заявки WB в `marketplace_returns`, `external_return_id = id` заявки,
  `posting_number = srid`.
- Финансы: детализация WB раскладывается на строки `finance_accruals` с `category`
  из `FinanceType` (`sale`, `refund`, `commission`, `logistics`, `storage`, `acquiring`,
  `penalty`, `other`). Баланс сохраняется в `finance_balances`.
- Реклама: кампании WB в `ad_campaigns` (тип/статус маппятся в `AdType`/`AdStatus`),
  плоская статистика агрегируется по кампании и дню в `ad_campaign_stats`.
- Отзывы: отзывы WB в `marketplace_reviews`, ответы — в `marketplace_review_comments`.
- Рейтинги: `rating` карточки масштабируется в `products.content_rating` (0–100).
- Цены и остатки: снимки `product_price_snapshots` / `product_stock_snapshots`
  с `marketplace = wildberries`.

## 6. Кабинет

Существующие сервисы кабинета расширены для `data_source = wb`:

- каталог, цены, остатки, заказы, финансы, реклама, отзывы, алерты, юнит-экономика,
  карточки товаров и отчёты читают WB-строки;
- Ozon- и demo-ветки сохранены;
- ответ на WB-отзыв отправляется в `POST /api/v1/feedbacks/answer` и сохраняется локально;
- страницы магазина показывают статус WB-подключения, последнюю синхронизацию,
  операции, ошибки и диагностику;
- административная карточка магазина, список магазинов и монитор синхронизации
  поддерживают WB;
- «Все магазины» выбирают `wb`, если в аккаунте есть WB-магазин и нет Ozon-магазинов.

## 7. Не входит в Stage 5

- Создание/изменение товаров, цен, остатков и кампаний через WB API.
- Управление заявками на возврат и спорами.
- Смешанный агрегат Ozon + WB поддерживается в read-сервисах кабинета: каждый реальный
  магазин определяется по своему marketplace. Ozon Performance и запись остаются
  per-store.
- Yandex Market API.
- Платёжный провайдер и продакшн-хардненинг.

## 8. Проверка

- `php artisan test` — feature tests, включая подключение WB и синхронизацию.
- `python3 -m unittest discover -s mock-wb/tests -v` — mock WB Stage 4.
- Локальный сценарий: WB-магазин с токеном `WB Home Mock`, проверка подключения,
  `wb:sync-dispatch` и просмотр разделов кабинета.
- Смешанный сценарий Ozon + WB: все разделы, фильтры `marketplace=ozon|wildberries`,
  агрегированные значения, CSV-экспорты и админ-карточки/действия WB.


## QA-проверка смешанного режима (Ozon + WB)

Проверены два магазина Demo Seller: Ozon `Хозтовары` (id 13) и WB `WB Home Mock` (id 14),
а также режим All stores.

- Все разделы кабинета и API отвечают 200 для каждого магазина и агрегата.
- Продукты, цены, остатки, заказы, финансы, реклама, отзывы, карточки, юнит-экономика,
  отчёты, CSV-экспорты и счётчики суммируются по Ozon + WB; фильтры `marketplace=ozon` и
  `marketplace=wildberries` дают данные только выбранного источника.
- WB order-feed: исправлена генерация заказов с будущими отметками времени (7 заказов),
  из-за которой API отдавал 652 вместо 659. Сид и существующие локальные данные исправлены;
  после повторной синхронизации в кабинете 659 WB-заказов.
- `sync_error`-алерты теперь учитывают фильтр marketplace; ошибка WB-синхронизации больше
  не попадает в срез Ozon.
- Админка: WB-карточка показывает только API-ключ без Ozon Client ID/Performance-полей;
  проверка WB, запуск каталога, монитор синхронизации и системный экран работают.
  После изменения `.env` воркеры queue/scheduler были перезапущены, повторный WB-каталог
  завершился успешно (100 записей).
