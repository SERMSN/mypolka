# myPolka — Marketplace analytics for sellers

myPolka is a lightweight SaaS dashboard for sellers on Wildberries, Ozon, and Yandex Market.
It is built on **Laravel 12**, **Blade**, **Tailwind CSS v4**, **Alpine.js**, and **ApexCharts**, using the
[TailAdmin Laravel](https://github.com/TailAdmin/tailadmin-laravel) free template for the layout, UI
primitives, dark/light theme store, and chart setup.

## Features

- **Guest landing** with product sections, responsive navigation, and a live ApexCharts preview.
  The preview includes a marketplace donut whose ApexCharts series colors and HTML legend dots are
  both driven by `config/marketplaces.php`.
- **Authentication** — sign in, sign up, forgot password, reset password, logout, and login throttling.
  Auth pages are built with TailAdmin's `x-ui.field` components.
- **Seller workspace** with TailAdmin sidebar, sticky top header, page breadcrumb, and flash messages.
  - Global cabinet filter in the header: all marketplaces/Ozon/WB/Yandex Market and periods
    (7/14 days, calendar month/quarter, 90 days, year). The selection is stored in `localStorage`
    and the URL.
  - Async overview with four KPI cards (revenue, orders, average order value and net profit),
    a revenue / net profit chart with metric tabs and a previous-period overlay, an attention
    signal list, channel, advertising and stock widgets, a monthly goal, ABC analysis, a change
    feed, top products, revenue structure and store accounts. Loading states use skeletons.
  - Products, stocks and finance pages: each combines an async insights summary (cards + donut)
    with a filterable, sortable and paginated table backed by dedicated JSON endpoints. Local
    filters, search, URL state and skeletons are supported, and the selected local filters are
    restored from the URL.
  - Changing the shared header filter refreshes every dependent widget and table asynchronously
    through the cabinet JSON APIs without a full page reload.
- **Orders section** at `/orders` with an async table backed by `GET /api/orders`: all sorting,
  status filter, pagination, active-filter chips, skeletons, error + retry state, URL state via
  `history.pushState`, and a page-size selector (`10`, `30`, `50`, `100`, `500`). Marketplace and
  period come from the shared header filter.
- **Localization** — English and Russian UI, including auth, landing, overview, products, stocks,
  finance, orders table, validation messages, dates via Carbon, and numbers/currencies via
  `NumberFormatter`.
  Use the language switcher in the profile menu or the compact switcher on the landing/auth pages.
  The choice is stored in the session and a one-year `locale` cookie.
- **Profile** — edit name, email, store name, and an optional store avatar. Validation is server-side
  and the form uses `x-ui.field` components.
- **Demo data** — every new registration gets a realistic demo workspace; the seeder additionally
  creates a demo account. Cabinet catalog, stock, goal and finance ledger fixtures are generated
  deterministically per seller from that workspace's orders.
- **myPolka branding** — full SVG logos for light/dark themes, an icon mark, SVG/ICO favicons and an
  Apple touch icon in `public/`. Brand colors and marketplace accents live in config and CSS tokens.
- **Dark / light theme** on the landing page, auth pages, dashboard, and profile. The preference is
  remembered in `localStorage`.
- **Docker / Laravel Sail** with MySQL, Redis, and Mailpit; Vite is configured for access from the host.

## Pages

| URL | Access | Description |
| --- | --- | --- |
| `/` | Guest | Landing page |
| `/login` | Guest | Sign in |
| `/register` | Guest | Create seller account |
| `/forgot-password` | Guest | Request a password reset link |
| `/reset-password/{token}` | Guest | Choose a new password |
| `/dashboard` | Auth | Async seller overview with KPI cards, chart, attention signals and widget board |
| `/orders` | Auth | Full orders section: sort, status filter, pagination and page-size |
| `/products` | Auth | Async product catalog: summaries, channel donut, filters, sorting and pagination |
| `/stocks` | Auth | Async stock page: stock summaries, channel donut, warehouse filter and table |
| `/finance` | Auth | Async finance ledger: summary cards, operation structure and filters |
| `/profile` | Auth | Seller profile |
| `/api/cabinet/overview` | Auth (JSON) | Filtered overview: KPI metrics, chart series and all widget data; `marketplace`, `period` |
| `/api/cabinet/products` | Auth (JSON) | Product catalog table; `marketplace`, `period`, `search`, `status`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/products/insights` | Auth (JSON) | Product summary cards and channel donut; `marketplace`, `period` |
| `/api/cabinet/stocks` | Auth (JSON) | Stock table; `marketplace`, `period`, `search`, `warehouse`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/stocks/insights` | Auth (JSON) | Stock summary cards and channel donut; `marketplace`, `period` |
| `/api/cabinet/finance` | Auth (JSON) | Finance ledger table; `marketplace`, `period`, `search`, `type`, `store`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/finance/insights` | Auth (JSON) | Finance summary cards and operation-structure donut; `marketplace`, `period` |
| `/api/orders` | Auth (JSON) | Seller orders: `sort`, `dir`, `page`, `per_page`, `status`, `marketplace`, `period` |
| `/locale/{locale}` | Guest/Auth | Switch UI language (`en` or `ru`) |

Legacy TailAdmin URLs `/signin` and `/signup` redirect to `/login` and `/register`.

The orders API accepts only whitelisted values:

- `sort`: `date`, `number`, `marketplace`, `total`, `status`
- `dir`: `asc`, `desc`
- `page`: positive integer (pages past the end are clamped to the last page)
- `per_page`: `10`, `30`, `50`, `100`, `500` (default `10`)
- `status`: `processing`, `shipped`, `delivered`, `cancelled`, `returned`
- `marketplace`: `wildberries`, `ozon`, `yandex_market`
- `period`: `7d`, `14d`, `month`, `quarter`, `90d`, `year` (optional; defaults to `month`)

Cabinet catalog pages use the same `marketplace` and `period` filters plus local table filters:

- Products (`/api/cabinet/products`): `search`, `status` (`active`, `out_of_stock`), and
  `sort` (`name`, `price`, `cost`, `margin`, `stock`, `status`, `revenue`, `units`)
- Stocks (`/api/cabinet/stocks`): `search`, `warehouse` (seller warehouse IDs such as `ozon`), and
  `sort` (`name`, `available`, `avg_daily_sales`, `days_of_stock`, `in_transit`)
- Finance (`/api/cabinet/finance`): `search`, `type` (`sale`, `commission`, `logistics`, `storage`,
  `refund`, `penalty`, `payout`, `adjustment`), `store` (seller account IDs), and
  `sort` (`date`, `amount`, `type`)

All cabinet tables validate `dir` (`asc`, `desc`), positive `page`, and `per_page`
(`10`, `30`, `50`, `100`, `500`; default `10`); pages past the end are clamped to the last page.
Insights endpoints accept only `marketplace` and `period`, so local table filters do not change
the summary cards and donut.

Rolling windows (`7d`, `14d`, `90d`) include today. Calendar presets (`month`, `quarter`, `year`)
run from the start of the current calendar period through today. All data is scoped to the
authenticated seller.

## Demo account

```text
Email:    demo@mypolka.test
Password: password
```

New registrations also receive deterministic demo orders, so the dashboard is populated immediately.

## Localization

Application strings live in:

- `lang/en/mypolka.php` and `lang/ru/mypolka.php` — all product copy
- `lang/{en,ru}/auth.php`, `passwords.php`, `validation.php`, `pagination.php` — framework messages
- `lang/en.json` — TailAdmin template strings that are not part of the product copy

Supported locales are defined in `config/app.php` under `available_locales`. `SetLocale` middleware
reads the locale from the session, then the `locale` cookie, then the application default, and syncs
PHP, Carbon, and `NumberFormatter` to it. `config/marketplaces.php` holds marketplace labels, brand
colors, and Tailwind dot classes; the same colors are mirrored as CSS variables in
`resources/css/app.css`.

## Tech stack

- Laravel 12 (PHP 8.4)
- MySQL 8.0, Redis, Mailpit
- Laravel Sail / Docker Compose
- Blade + Alpine.js (no React/Vue/Livewire)
- Tailwind CSS v4 via `@tailwindcss/vite`
- ApexCharts (already bundled by TailAdmin)
- Vite 7

## Getting started (Docker / Sail)

Prerequisites: Docker with Compose, and Composer (or use the container command below).
Node 22+ is only needed if you want to run Vite on the host instead of inside Sail.

```bash
cp .env.example .env

# Install PHP dependencies if vendor/ is missing (uses PHP 8.4 even if your host PHP is different).
docker run --rm -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" -w /var/www/html \
    laravelsail/php84-composer:latest composer install --ignore-platform-reqs

./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate   # only if APP_KEY is empty
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail artisan storage:link
```

The database settings in `.env.example` already match the Sail MySQL service:

```env
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=marketplace_analytics
DB_USERNAME=sail
DB_PASSWORD=password
```

Then build the frontend:

```bash
npm install
npm run build
```

or start the Vite dev server, which is reachable from the host on port **5173**:

```bash
npm run dev                 # from the host
# or
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

Open [http://localhost](http://localhost). Mailpit is available at
[http://localhost:8025](http://localhost:8025).

If you use a fresh clone and `vendor/` already exists, `./vendor/bin/sail up -d` is enough to start
the containers (after `.env` is present). `docker compose up -d` works as well once the Sail binary
and environment are in place.

## Environment notes

- `APP_NAME=myPolka`; the mail sender defaults to `noreply@mypolka.test`.
- `DB_HOST=mysql` (container service name, not `127.0.0.1`).
- Ports published to the host by `docker-compose.yml`: app `80`, Vite `5173`, MySQL `3306`,
  Redis `6379`, Mailpit `1025` and `8025`.
- `WWWUSER` / `WWWGROUP` can be adjusted in `.env` if your host user differs.
- Session and cache use the `file` stores in `.env`; the default `database` stores also work after
  migrations.
- Uploaded avatars are stored on the `public` disk (`storage/app/public/avatars`). Run
  `sail artisan storage:link` once after cloning.

## Tests

```bash
./vendor/bin/sail artisan test
```

The suite uses Laravel's testing environment with in-memory SQLite (as configured in `phpunit.xml`),
so it does not touch the MySQL database. It covers registration, login/logout, password reset,
the async overview shell and API (period ranges, marketplace filtering, previous-period comparison,
KPI and widget payloads, low-stock attention, goal and tenant isolation), the products, stocks and
finance pages and JSON APIs (local filters, search, sorting, pagination, validation, stock summary
math, finance ledger consistency, returned-order refunds and localization), the period resolver,
the orders page/API (page sizes, sorting, filters and tenant isolation), localization
(session/cookie switching and Russian copy), marketplace color consistency, and profile updates
including avatar upload/removal.

## Project structure (highlights)

```text
app/
├── Http/Controllers/Api/OrderController.php  # async orders endpoint
├── Http/Controllers/Api/Cabinet/             # overview, products, stocks and finance JSON APIs
├── Http/Controllers/Auth/                    # session auth + password reset controllers
├── Http/Controllers/DashboardController.php
├── Http/Controllers/FinanceController.php
├── Http/Controllers/LocaleController.php
├── Http/Controllers/OrdersController.php
├── Http/Controllers/ProfileController.php
├── Http/Controllers/ProductsController.php
├── Http/Controllers/StocksController.php
├── Http/Middleware/SetLocale.php
├── Http/Requests/                            # auth/profile, cabinet filter, and table index requests
├── Models/                                   # User, Seller, Order, OrderItem
├── Services/Cabinet/                         # per-seller fixtures, analytics, finance and overview
├── Services/DemoDataService.php              # deterministic demo workspace generator
└── Support/
    ├── Cabinet/                              # periods, enums and table sort/pagination helpers
    └── Format.php                            # locale-aware number/currency/date formatting

config/
├── app.php                                   # available_locales
├── marketplaces.php                          # labels, brand colors, dot classes
└── page-meta.php

lang/
├── en/ and ru/                               # mypolka, auth, passwords, validation, pagination
└── en.json                                   # TailAdmin template strings

resources/views/
├── pages/landing.blade.php
├── pages/auth/                               # signin, signup, forgot-password, reset-password
├── pages/dashboard.blade.php
├── pages/products.blade.php
├── pages/stocks.blade.php
├── pages/finance.blade.php
├── pages/orders.blade.php
├── pages/profile.blade.php
├── components/locale-switcher.blade.php
├── components/brand/                         # myPolka logo + mark
├── components/cabinet/                       # reusable insights and table-shell components
└── components/main/
    ├── auth/shell.blade.php
    ├── landing/hero-preview.blade.php
    └── dashboard/seller/                     # overview widgets, chart shell and async orders table

resources/js/components/
├── cabinet-insights.js                       # Alpine async summary cards/donut
├── cabinet-overview.js                       # Alpine async overview board
├── cabinet-table.js                          # Alpine async products/stocks/finance tables
├── chart/dashboard/seller-overview-chart.js  # revenue/net profit line chart
├── chart/dashboard/seller-marketplaces.js
└── orders-table.js                           # Alpine async Orders table

public/assets/images/
├── logo/                                     # myPolka SVG logos
└── favicon/                                  # SVG, PNG, Apple touch icon
```

## Credits

Based on the free [TailAdmin Laravel](https://github.com/TailAdmin/tailadmin-laravel) template.
Keep the original `LICENSE` in mind when reusing the template.
