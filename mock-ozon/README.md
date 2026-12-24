# Mock Ozon API

Локальный Ozon-совместимый API для разработки и браузерного QA Stage 4. Сервис работает в отдельном контейнере `mock-ozon` в сети `sail`, имеет собственную SQLite-базу и тестовый магазин.

Контейнер использует уже собираемый образ Sail (`sail-8.4/app`), в котором есть Python 3.12, поэтому отдельный Python-образ не требуется.

## Запуск

```bash
cd /run/media/wrcs/docs/projects/mypolka/prj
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

## Тестовый магазин

| Параметр | Значение |
|---|---|
| Магазин | Nordic Home Mock |
| Seller API | `Client-Id: 1000001`, `Api-Key: mock-ozon-api-key` |
| Performance API | `client_id: mock-performance@advertising.performance.ozon.ru`, `client_secret: mock-performance-secret` |
| Валюта | RUB |
| Подписка | Premium Pro |
| Товары | 10 |
| Отправления | 281 (FBS/rFBS и FBO, включая split-orders) |
| Возвраты | 3 |
| Отзывы | 25 |
| Рекламные кампании | 4 |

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

## База и сброс

SQLite-база хранится в named volume `mock-ozon-data` в контейнере: `/app/data/ozon.sqlite`. При первом запуске она создаётся автоматически.

Сбросить тестовые данные:

```bash
docker compose exec mock-ozon python3 seed.py --reset
# или без входа в контейнер:
curl -X POST http://localhost:8090/__mock/reset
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
