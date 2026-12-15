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
  - 30-day revenue, order count, average order value, and units-sold cards with comparisons.
  - Revenue-by-month area chart and revenue-by-marketplace donut (ApexCharts, theme-aware).
  - Dashboard shows the latest 10 orders as a compact snapshot (no filters or pagination).
- **Orders section** at `/orders` with an async table backed by `GET /api/orders`: all sorting,
  status/marketplace filters, pagination, active-filter chips, skeletons, error + retry state, URL
  state via `history.pushState`, and a page-size selector (`10`, `30`, `50`, `100`, `500`).
- **Localization** — English and Russian UI, including auth, landing, dashboard, orders table,
  validation messages, dates via Carbon, and numbers/currencies via `NumberFormatter`.
  Use the language switcher in the profile menu or the compact switcher on the landing/auth pages.
  The choice is stored in the session and a one-year `locale` cookie.
- **Profile** — edit name, email, store name, and an optional store avatar. Validation is server-side
  and the form uses `x-ui.field` components.
- **Demo data** — every new registration gets a realistic demo workspace; the seeder additionally
  creates a demo account.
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
| `/dashboard` | Auth | Seller dashboard + latest 10 orders |
| `/orders` | Auth | Full orders section: sort, filters, pagination and page-size |
| `/profile` | Auth | Seller profile |
| `/api/orders` | Auth (JSON) | Seller orders: `sort`, `dir`, `page`, `per_page`, `status`, `marketplace` |
| `/locale/{locale}` | Guest/Auth | Switch UI language (`en` or `ru`) |

Legacy TailAdmin URLs `/signin` and `/signup` redirect to `/login` and `/register`.

The orders API accepts only whitelisted values:

- `sort`: `date`, `number`, `marketplace`, `total`, `status`
- `dir`: `asc`, `desc`
- `page`: positive integer (pages past the end are clamped to the last page)
- `per_page`: `10`, `30`, `50`, `100`, `500` (default `10`)
- `status`: `processing`, `shipped`, `delivered`, `cancelled`, `returned`
- `marketplace`: `wildberries`, `ozon`, `yandex_market`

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
dashboard metrics/charts + latest-10 snapshot, the dedicated orders page and page-size selector,
localization (session/cookie switching and Russian copy), marketplace color consistency, the orders
JSON API (whitelist validation, sorting, filters, pagination, page sizes, tenant isolation), and
profile updates including avatar upload/removal.

## Project structure (highlights)

```text
app/
├── Http/Controllers/Api/OrderController.php  # async orders endpoint
├── Http/Controllers/Auth/                    # session auth + password reset controllers
├── Http/Controllers/DashboardController.php
├── Http/Controllers/LocaleController.php
├── Http/Controllers/OrdersController.php
├── Http/Controllers/ProfileController.php
├── Http/Middleware/SetLocale.php
├── Http/Requests/                            # auth, profile, and OrderIndexRequest validation
├── Models/                                   # User, Seller, Order, OrderItem
├── Services/DemoDataService.php              # deterministic demo workspace generator
└── Support/Format.php                        # locale-aware number/currency/date formatting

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
├── pages/orders.blade.php
├── pages/profile.blade.php
├── components/locale-switcher.blade.php
├── components/brand/                         # myPolka logo + mark
└── components/main/
    ├── auth/shell.blade.php
    ├── landing/hero-preview.blade.php
    └── dashboard/seller/                     # metrics, charts, recent-orders and async orders table

resources/js/components/
├── chart/dashboard/landing-revenue.js
├── chart/dashboard/seller-revenue.js
├── chart/dashboard/seller-marketplaces.js
└── orders-table.js                           # Alpine async Orders table

public/assets/images/
├── logo/                                     # myPolka SVG logos
└── favicon/                                  # SVG, PNG, Apple touch icon
```

## Credits

Based on the free [TailAdmin Laravel](https://github.com/TailAdmin/tailadmin-laravel) template.
Keep the original `LICENSE` in mind when reusing the template.
