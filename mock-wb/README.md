# Mock Wildberries API — Stage 4 advertising, feedbacks and item rating

Локальный Wildberries-совместимый API для разработки и QA. Сервис работает в отдельном
контейнере `mock-wb` в сети `sail`, имеет собственную SQLite-базу в volume `mock-wb-data`.
Stage 4 добавляет **рекламу, отзывы и item-rating** и наполняет первый профиль
`WB Home Mock` кампаниями, отзывами и рейтингами. Следующий этап — подключение WB в
приложении.

Контейнер использует образ Sail (`sail-8.4/app`) с Python 3.12; отдельный Python-образ не нужен.

## Запуск

```bash
cd <путь-к-репозиторию>/prj
docker compose up -d mock-wb
```

Проверка:

```bash
curl http://localhost:8092/__mock/health
```

Порт на хосте — `FORWARD_MOCK_WB_PORT`, по умолчанию `8092` (в контейнере — `8090`).
Внутри сети Sail сервис доступен как `mock-wb:8090` и через host-aliases доменов WB.

## Хосты

Wildberries использует несколько доменов. Mock эмулирует их через Docker network aliases и
маршрутизацию по заголовку `Host`.

| Домен | API | Категория токена |
|---|---|---|
| `common-api.wb-mock.test` | general | любая |
| `content-api.wb-mock.test` | content | `content` |
| `discounts-prices-api.wb-mock.test` | prices | `prices` |
| `marketplace-api.wb-mock.test` | marketplace | `marketplace` |
| `seller-analytics-api.wb-mock.test` | analytics | `analytics` |
| `finance-api.wb-mock.test` | finance | `finance` |
| `advert-api.wb-mock.test` | promotion | `promotion` |
| `feedbacks-api.wb-mock.test` | questions | `questions` |
| `returns-api.wb-mock.test` | returns | `returns` |
| `statistics-api.wb-mock.test` | statistics | `statistics` |

Для запросов с хоста:

```bash
curl http://localhost:8092/ping \
  -H 'Host: content-api.wb-mock.test' \
  -H "Authorization: $WB_TOKEN"
```

Неизвестный `Host` возвращает `404`. Запрос к методу общего API с другого домена также
возвращает `404`; запросу с токеном без категории домена — `403`.

## Профили

| Профиль | SID | Токен | Права |
|---|---|---|---|
| `WB Home Mock` | `11111111-1111-4111-8111-111111111111` | Personal | content, analytics, prices, marketplace, statistics, promotion, questions, returns, finance; read/write |
| `WB Limited Mock` | `22222222-2222-4222-8222-222222222222` | Base | content, prices, marketplace; read-only |
| `WB Limited Mock` | — | Base (expired) | content, prices; read-only; истёкший |

`WB Home Mock` — основной профиль для локальной интеграции: 100 карточек, 100 цен,
2 склада продавца, 3 склада WB, остатки, заказы, финансы, возвраты, реклама, отзывы и
item-rating. `WB Limited Mock` нужен для проверки `401`/`403` и пустых данных: у него нет
Analytics, Finance, Returns, Promotion и Feedbacks, а токен только на чтение.
SID, TIN и страна профилей фиксированы; токены генерируются при первичном seed и живут 180 дней.

## Токены

Токен — JWT, как в production WB API. Payload содержит:

- `acc` — тип токена: `1` Base, `2` Test, `3` Personal, `4` Service;
- `s` — битовая маска категорий и бит `30` (read-only);
- `exp` — срок действия;
- `sid` — ID продавца;
- `id` — ID токена;
- `c` — код страны;
- `t` — признак тестового токена;
- `for` — `self` для Personal и `asid:<id>` для Service (у Base отсутствует).

Токены выдаются в заголовке `Authorization` **без** префикса `Bearer`.

Посмотреть токены текущей базы:

```bash
docker compose exec mock-wb python3 seed.py --show-tokens
```

Сброс пересоздаёт базу и токены:

```bash
docker compose exec mock-wb python3 seed.py --reset --show-tokens
docker compose exec mock-wb python3 seed.py --show-tokens
# или без входа в контейнер:
curl -X POST http://localhost:8092/__mock/reset
```

Подпись JWT использует `MOCK_WB_JWT_SECRET` (по умолчанию `mock-wb-jwt-secret`). Менять
секрет после seed не нужно: старые токены перестанут проходить проверку, пока база не будет
пересоздана.

## Методы Stage 4

General:

| Метод | Хост | Назначение |
|---|---|---|
| `GET /__mock/health` | любой | статус, профили, токены (метаданные), хосты и счётчики |
| `POST /__mock/reset` | любой | пересоздать базу и токены |
| `GET /ping` | любой известный домен | проверка соединения и категории токена |
| `GET /api/v1/seller-info` | `common-api` | `name`, `sid`, `tin`, `country` |

Content:

| Метод | Назначение |
|---|---|
| `POST /content/v2/get/cards/list` | карточки, курсор `updatedAt`/`nmID`, фильтры и сортировка |
| `GET /content/v2/object/parent/all` | родительские категории |
| `GET /content/v2/object/all` | предметы с фильтрами `name`, `parentID`, `limit`, `offset` |
| `GET /content/v2/object/charcs/{subjectId}` | характеристики предмета |
| `GET /api/content/v1/brands` | бренды предмета по `subjectId` |

Цены:

| Метод | Назначение |
|---|---|
| `GET /api/v2/list/goods/filter` | цены, скидки, клубные скидки и размеры; `limit`, `offset`, `filterNmID` |
| `POST /api/v2/list/goods/filter` | товары с ценами по `nmList` |
| `GET /api/v2/list/goods/size/nm` | размеры товара с ценами по `nmID` |

Остатки:

| Метод | Хост | Назначение |
|---|---|---|
| `GET /api/v3/warehouses` | `marketplace-api` | склады продавца |
| `GET /api/v3/offices` | `marketplace-api` | склады WB |
| `POST /api/v3/stocks/{warehouseId}` | `marketplace-api` | FBS-остатки по `chrtIds` |
| `POST /api/analytics/v1/stocks-report/wb-warehouses` | `seller-analytics-api` | FBO-остатки по складам WB |
| `POST /api/analytics/v1/stocks-report/seller-warehouses` | `seller-analytics-api` | FBS-остатки по складам продавца |

Заказы FBS и order-feed:

| Метод | Хост | Назначение |
|---|---|---|
| `GET /api/v3/orders/new` | `marketplace-api` | новые сборочные задания FBS |
| `GET /api/v3/orders?limit=&next=` | `marketplace-api` | FBS-сборочные задания, offset-пагинация |
| `POST /api/v3/orders/status` | `marketplace-api` | статусы сборочных заданий по ID |
| `POST /api/analytics/v1/order-feed` | `seller-analytics-api` | лента заказов/продаж/отмен/возвратов за период до 31 дня |

Финансы:

| Метод | Хост | Назначение |
|---|---|---|
| `POST /api/finance/v1/sales-reports/list` | `finance-api` | список отчётов реализации, `period=daily|weekly` |
| `POST /api/finance/v1/sales-reports/detailed/{reportId}` | `finance-api` | детализация отчёта, `rrdId`, `limit`, `fields` |
| `POST /api/finance/v1/sales-reports/detailed` | `finance-api` | детализация за период |
| `GET /api/v1/account/balance` | `finance-api` | текущий баланс и сумма к выводу |

Возвраты:

| Метод | Хост | Назначение |
|---|---|---|
| `GET /api/v1/claims` | `returns-api` | заявки покупателей на возврат: `is_archive`, `id`, `nm_id`, `limit`, `offset` |

Реклама:

| Метод | Хост | Назначение |
|---|---|---|
| `GET /adv/v1/promotion/count` | `advert-api` | количества кампаний по типам и статусам |
| `GET /api/advert/v3/adverts` | `advert-api` | кампании: `advertIds`, `statuses`, `paymentType`, `next`, `limit` |
| `GET /api/advert/v4/fullstats` | `advert-api` | плоская статистика за период до 31 дня: `advertIds`, `beginDate`, `endDate` |
| `GET /adv/v1/upd` | `advert-api` | история фактических затрат за период до 31 дня |
| `POST /api/advert/v2/budget` | `advert-api` | остатки бюджетов кампаний по `advertIds` |
| `GET /adv/v1/balance` | `advert-api` | баланс рекламного счёта, бонусы и промо-бонусы |

Отзывы:

| Метод | Хост | Назначение |
|---|---|---|
| `GET /api/v1/feedbacks` | `feedbacks-api` | отзывы: `isAnswered`, `take`, `skip`, `order`, `dateFrom`, `dateTo`, `nmId` |
| `GET /api/v1/feedbacks/count` | `feedbacks-api` | количество отзывов с фильтром `isAnswered` |
| `GET /api/v1/feedbacks/count-unanswered` | `feedbacks-api` | количество неотвеченных и оценка продавца |
| `GET /api/v1/feedbacks/archive` | `feedbacks-api` | архив отзывов |
| `GET /api/v1/feedback` | `feedbacks-api` | отзыв по `id` |
| `POST /api/v1/feedbacks/answer` | `feedbacks-api` | ответ на отзыв (`id`, `text`) |
| `PATCH /api/v1/feedbacks/answer` | `feedbacks-api` | редактирование ответа |

Item-rating:

| Метод | Хост | Назначение |
|---|---|---|
| `POST /api/analytics/v2/item-rating` | `seller-analytics-api` | рейтинг продавца, прирост оценок и рейтинги товаров; `currentPeriod`, `orderBy`, `offset`, фильтры |

`/ping` возвращает `{"Status":"OK","TS":"..."}`. `/api/v1/seller-info` принимает токен любой
категории. Остальные методы требуют действующий JWT и категорию домена. `/__mock/*` доступны
без авторизации.

## Данные Stage 4

`WB Home Mock`:

- 5 родительских категорий, 20 предметов, 6 брендов;
- 100 карточек: 20 товарных групп × 5 вариантов, у каждой карточки фото, характеристики,
  размер `chrtID` и баркод;
- 100 цен с обычной скидкой 20% и скидкой WB Клуба 5%;
- 2 склада продавца и 3 склада WB;
- 500 строк текущих остатков (FBS + FBO);
- 3 500 строк истории остатков за 7 дней;
- 659 заказов за 30 дней в `order-feed`, из них 472 FBS-сборочных задания;
- 34 отчёта реализации (daily + weekly), 1 156 строк детализации;
- 85 заявок покупателей на возврат;
- баланс продавца;
- 4 рекламные кампании, 1 080 строк статистики за 30 дней и баланс рекламного счёта;
- 200 отзывов за 30 дней, из них 58 неотвеченных; рейтинг продавца 4.46;
- 100 строк item-rating для карточек.

FBS-заказы содержат `Order`/`OrderNew` payload, `srid`, `rid`, `orderUid`, `chrtId`,
`warehouseId`, `officeId`, цены, баркоды и статусы. Лента заказов отдаёт
`created`/`buyout`/`cancel`/`return`/`returnDefective`, `cancelType`, склад, регион,
населённый пункт, `sellerPrice` и `isB2b`. Финансовые отчёты и детализации содержат
`reportId`, `rrdId`, `srid`, `orderUid`, `nmId`, `saleDt`, `retailAmount`, `forPay`,
комиссии и логистику. Возвраты отдаются в формате заявок покупателей.

Рекламные кампании содержат `V3GetAdverts`-payload, размещения, ставки, бюджеты и статистику
`V4FullStatsRow` с `views`, `clicks`, `ctr`, `cpc`, `sum`, `orders`, `cr`, `shks`,
`sumPrice`. История затрат `upd` и бюджеты кампаний согласованы с этими строками. Отзывы
отдаются в формате WB feedbacks с товаром, оценкой, ответом и признаком ответа. Item-rating
содержит рейтинг продавца, прирост оценок по звёздам, рейтинг карточки, рейтинг по отзывам,
распределение оценок, `disqualified` и `isShadowed`.

`WB Limited Mock` остаётся без данных: его content/prices/marketplace-методы возвращают
пустые списки, а analytics/finance/returns/promotion/feedbacks — `403`.

## Тесты

```bash
python3 -m unittest discover -s mock-wb/tests -v
```

Тесты проверяют health, профили, JWT-claims, типы/категории токенов, истёкший токен, хосты,
категорийные `403`, `/ping`, `/seller-info`, reset, изоляцию профилей, карточки и курсор,
категории/характеристики/бренды, цены, FBS/FBO-остатки, FBS-заказы и статусы, order-feed,
finance v1, баланс, возвраты, рекламу, отзывы, item-rating и пустой `WB Limited Mock`.

## Дальше по плану

- Stage 5: подключение WB в приложении.

Следующий шаг — Stage 5: подключение WB в приложении.
