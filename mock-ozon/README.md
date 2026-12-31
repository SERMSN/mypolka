# Mock Ozon API

Локальный Ozon-совместимый API для разработки и браузерного QA Stage 4. Сервис работает в отдельном контейнере `mock-ozon` в сети `sail`, имеет собственные SQLite-базы и три тестовых магазина.

Контейнер использует уже собираемый образ Sail (`sail-8.4/app`), в котором есть Python 3.12, поэтому отдельный Python-образ не требуется.

## Запуск

```bash
cd <путь-к-репозиторию>/prj
./vendor/bin/sail up -d
# или только mock:
docker compose up -d mock-ozon
```

Сервис доступен:

- из контейнера приложения: `http://mock-ozon:8090`;
- с хоста: `http://localhost:8090`.

Проверка:

```bash
curl http://localhost:8090/__mock/health
```

Ответ содержит общий статус, список магазинов `stores`, их счётчики и суммарные значения. Ключи
магазинов изолированы: запрос с ключами Nordic Home видит только Nordic Home, а с ключами
AutoDrive — только AutoDrive.

## Тестовые магазины

### Nordic Home Mock

| Параметр | Значение |
|---|---|
| Магазин | Nordic Home Mock |
| Seller API | `Client-Id: 1000001`, `Api-Key: mock-ozon-api-key` |
| Performance API | `client_id: mock-performance@advertising.performance.ozon.ru`, `client_secret: mock-performance-secret` |
| Валюта | RUB |
| Подписка | Premium Pro |
| Товары | 100 |
| Отправления | ≈9 100 (50 заказов в день с 01.07.2026, FBS/rFBS и FBO, включая split-orders) |
| Возвраты | 120 |
| Отзывы | 400 |
| Рекламные кампании | 4 |

Симуляция работы магазина начинается **1 июля 2026 года**: ежедневно создаётся 50 заказов, часть из них
разбивается на несколько отправлений. Для заказов генерируются финансовые начисления, возвраты,
отзывы и комментарии, остатки по складам и статистика рекламных кампаний. Количество отправлений
зависит от текущей даты: например, в датасете на 28.12.2026 — 9 123 отправления и 58 875
финансовых начислений. При обращении к mock после смены даты недостающие дни дозаполняются
автоматически: новые отправления, финансовые начисления и статистика рекламных кампаний.
Товары, возвраты и отзывы при этом не создаются.

### AutoDrive Mock

| Параметр | Значение |
|---|---|
| Магазин | AutoDrive Mock |
| Seller API | `Client-Id: 1000002`, `Api-Key: mock-ozon-auto-api-key` |
| Performance API | `client_id: mock-performance-auto@advertising.performance.ozon.ru`, `client_secret: mock-performance-auto-secret` |
| Валюта | RUB |
| Подписка | Premium Pro |
| Товары | 40 (автомобильная тематика: масла, аксессуары, электроника, шины) |
| Отправления | ≈520 (FBS/rFBS и FBO, включая split-orders) |
| Возвраты | 15 |
| Отзывы | 120 |
| Рекламные кампании | 4 |

AutoDrive Mock — свежий магазин: продажи и активность начинаются **1 октября 2026 года**, в день
создаётся от 1 до 10 заказов. У каждого товара есть отзывы (по 3 на SKU), остатки по складам,
финансовые начисления и рекламная статистика. Магазин авторизуется своими ключами и хранит данные
в отдельном SQLite-файле; запросы с ключами Nordic Home не смешиваются с AutoDrive.

Seller API использует заголовки `Client-Id` и `Api-Key`. Performance API использует OAuth-токен:

```bash
curl -X POST http://localhost:8090/api/client/token \
  -H 'Content-Type: application/json' \
  -d '{
    "client_id": "mock-performance@advertising.performance.ozon.ru",
    "client_secret": "mock-performance-secret",
    "grant_type": "client_credentials"
  }'
```

### Хозтовары

| Параметр | Значение |
|---|---|
| Магазин | Хозтовары |
| Seller API | `Client-Id: 1000003`, `Api-Key: mock-ozon-household-api-key` |
| Performance API | `client_id: mock-performance-household@advertising.performance.ozon.ru`, `client_secret: mock-performance-household-secret` |
| Валюта | RUB |
| Подписка | Premium Pro |
| Товары | 100 (уборка, стирка, кухня, ванная, хранение) |
| Отправления | ≈298 за 25–31 декабря 2026 |
| Возвраты | 8 |
| Отзывы | 160 |
| Рекламные кампании | 4 |

Хозтовары — магазин с темой бытовых товаров. Он создан 25 декабря 2026 года и содержит
недельную активность: 298 отправлений, финансовые начисления, 8 возвратов, отзывы и статистику
четырёх рекламных кампаний. Движение поддерживается автоматически через `extend_activity`, пока
магазин существует.

## База и сброс

SQLite-базы хранятся в named volume `mock-ozon-data` в контейнере: `/app/data/ozon.sqlite` для Nordic Home Mock, `/app/data/ozon-auto.sqlite` для AutoDrive Mock и `/app/data/ozon-household.sqlite` для Хозтоваров. При первом запуске они создаются автоматически. Volume переживает остановку и перезапуск контейнера (`docker compose stop`, `docker compose restart`, `docker compose down` без `-v`). Данные удаляются только при явном сбросе через `seed.py --reset` или `/__mock/reset` (либо при удалении volume командой `docker compose down -v`); сброс пересоздаёт все три магазина.

Сбросить тестовые данные:

```bash
docker compose exec mock-ozon python3 seed.py --reset
# или без входа в контейнер:
curl -X POST http://localhost:8090/__mock/reset
```

## Продление активности

Mock-БД сидируются на дату запуска, поэтому без продления новые заказы и начисления перестают
появляться. При первом запросе к Seller API, Performance API или `/__mock/health` mock сам
добавляет пропущенные дни: отправления, финансовые начисления и статистику кампаний. Товары,
возвраты и отзывы остаются без изменений, существующие записи не перезаписываются.

Продлить вручную:

```bash
docker compose exec mock-ozon python3 seed.py --extend
# или без входа в контейнер:
curl -X POST http://localhost:8090/__mock/extend
```

Для локального запуска без Docker:

```bash
python3 mock-ozon/seed.py --db .preview/mock-ozon-test/ozon.sqlite --reset
MOCK_OZON_DB=$PWD/.preview/mock-ozon-test/ozon.sqlite \
  MOCK_OZON_HOST=127.0.0.1 MOCK_OZON_PORT=18090 \
  python3 mock-ozon/server.py
```

## Реализованные методы

### Seller API

- `POST /v1/roles`
- `POST /v1/seller/info`
- `POST /v3/product/list`
- `POST /v3/product/info/list`
- `POST /v4/product/info/attributes`
- `POST /v1/product/info/description`
- `POST /v1/product/rating-by-sku`
- `POST /v2/product/pictures/info`
- `POST /v1/description-category/tree`
- `POST /v1/description-category/attribute`
- `POST /v5/product/info/prices`
- `POST /v4/product/info/stocks`
- `POST /v2/product/info/stocks-by-warehouse/fbs`
- `POST /v1/product/info/stocks-by-warehouse/fbo`
- `POST /v1/analytics/stocks`
- `POST /v1/analytics/turnover/stocks`
- `POST /v2/warehouse/list`
- `POST /v1/warehouse/ozon/list`
- `POST /v4/posting/fbs/list`
- `POST /v3/posting/fbs/get`
- `POST /v3/posting/fbo/list`
- `POST /v2/posting/fbo/get`
- `POST /v1/returns/list`
- `POST /v1/finance/accrual/types`
- `POST /v1/finance/accrual/by-day`
- `POST /v1/finance/accrual/postings`
- `POST /v1/finance/balance`
- `POST /v1/finance/cash-flow-statement/list`
- `POST /v2/finance/realization`
- `POST /v1/finance/realization/posting`
- `POST /v2/review/list`
- `POST /v1/review/comment/list`
- `POST /v1/review/comment/create`
- `POST /v2/review/info`
- `POST /v2/review/count`

### Performance API

- `POST /api/client/token`
- `GET /api/client/campaign`
- `GET /api/client/campaign/{campaignId}/objects`
- `POST /api/client/statistics`
- `GET /api/client/statistics/{UUID}`
- `GET /api/client/statistics/report?UUID=...`
- `GET /api/client/statistics/campaign/product`
- `GET /api/client/statistics/daily`

## Особенности ответов

- Ответы повторяют структуру Ozon: `result`, `items`, `postings`, `returns`, `reviews`, `cashflows` и т.д.
- FBS-отправления содержат блок `customer`, FBO — нет.
- `financial_data` и `analytics_data` в списках отправлений возвращаются только при `with.financial_data=true` / `with.analytics_data=true`.
- Даты — UTC в формате RFC3339 с `Z`; финансовые даты — `YYYY-MM-DD`.
- Суммы в большинстве Seller API-ответов — строки, в Performance-статистике — числа.
- Performance-статистика отдаётся в CSV: BOM, разделитель `;`, русские заголовки, десятичная запятая. Для одной кампании — CSV, для нескольких — ZIP с файлами `<campaign_id>.csv`.
- `POST /api/client/statistics` создаёт отчёт сразу в состоянии `OK`; это упрощение по сравнению с реальным асинхронным Ozon.
- `X-Mock-Error: 429:TOO_MANY_REQUESTS` (или `403:NO_SUBSCRIPTION`) можно использовать для проверки обработки ошибок. Для `429` возвращается `Retry-After: 1`.

## Тесты

```bash
python3 -m unittest discover -s mock-ozon/tests -v
```

или внутри контейнера:

```bash
docker compose exec mock-ozon python3 -m unittest discover -s tests -v
```

## Что не реализовано

- Seller API OAuth для production-сценария (используются `Client-Id` + `Api-Key`; Performance — Bearer-токен).
- FBP-отправления.
- Push-уведомления.
- Операции создания/изменения товаров, цен, остатков, сборки и отмены заказов.
- Чаты, вопросы, акции, поставки и управление складом.
- JSON-варианты Performance-отчётов (`/json`).

Mock предназначен только для локальной разработки и тестов. Не публикуйте его в интернет.
