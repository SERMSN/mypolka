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
  Registration asks for email, mobile phone and INN; name and store are added later. Existing
  email, phone or INN blocks registration. Sign-in accepts either email or phone. Auth pages are
  built with TailAdmin's `x-ui.field` components.
- **Seller workspace** with TailAdmin sidebar, sticky top header, page breadcrumb, and flash messages.
  - Global cabinet filter in the header: a store selector (All stores or one store), a marketplace
    filter that follows the selected store, and periods (1/7/14 days, calendar month/quarter, 90 days,
    year). A single-marketplace store highlights that marketplace; All stores exposes all
    marketplace choices and aggregates every owned store. Marketplace/period selection is stored
    in `localStorage` and the URL; the selected store is kept in the session.
  - Async overview with four KPI cards (revenue, orders, average order value and net profit),
    a revenue / net profit chart with metric tabs and a previous-period overlay, an attention
    signal list, channel, advertising and stock widgets, ABC analysis, a change feed, top
    products, revenue structure and store accounts. Loading states use skeletons.
  - KPI and summary blocks across the cabinet use the same compact dashboard-style cards with
    icon tiles, label/value/hint hierarchy and skeletons. KPI cards fill a full-width row
    (4 across; 6 for Products); below, the channel/quality donut is paired with a companion
    ranking/details block.
  - Products, stocks and finance pages: each combines an async insights summary (cards + donut +
    details ranking)
    with a filterable, sortable and paginated table backed by dedicated JSON endpoints. Local
    filters, search, URL state and skeletons are supported, and the selected local filters are
    restored from the URL.
  - Marketing and feedback pages: advertising (summary, top campaigns with DRR rings, status/type
    filters and a daily-dynamics modal), prices (current snapshot, changes, history chart/modal),
    reviews (rating distribution, answer status, reply modal) and alerts (severity/type/status,
    open/resolved workflow). Demo review replies and alert resolutions use the seller session;
    Ozon review replies and alert resolutions are persisted. Sidebar badges show unanswered
    reviews and open alerts for the current filter.
  - Multi-store workspaces: one profile can create several stores, each tied to one marketplace
    with its own name, connection credentials and data. Only fields required by the selected
    marketplace are shown (Ozon additionally needs a Client ID; Wildberries and Yandex Market
    need an API key). The header store filter can show all stores or one store; All stores
    aggregates analytics and orders and exposes every marketplace filter. The separate `/stores`
    module handles create/edit/switch/delete and exposes a per-account store limit hook for
    future subscription plans. New accounts and stores start empty. The old demo store of Demo
    Seller was removed; the account now has the mock Ozon API store «Хозтовары» with 100 household
    products and a week of activity. Ozon stores can validate their Seller and Performance credentials through
    the “Check connection” action. The product catalog is queued and synchronized into the local
    `products` table by the queue worker; scheduled sync runs and their errors are tracked.
    Prices and stocks are synchronized into daily price/stock snapshots; the Prices and Stocks
    pages use the real per-warehouse data, and stock rows expose a snapshot history modal. FBS/FBO
    postings, returns and accrual finance/balance
    are synchronized as well, so Orders, Finance, Dashboard and Unit Economics use real Ozon
    postings; Finance uses the accrual rows. Performance campaigns and daily statistics are
    synchronized too, so Advertising and the advertising part of Dashboard/Unit Economics use
    actual Ozon ad spend. Reviews, comments and seller replies are synchronized as well, and
    Ozon product cards are scored from real catalog, attributes, media flags and content rating.
    Ozon alerts are derived from those real tables and actual sync runs. The store operations
    page shows role-method and review API access diagnostics, run metrics, classified errors,
    manual retries and full reconciliation; its runs and errors tables support search, filters,
    sorting and pagination.
    Store avatars are removed; only the profile avatar remains.
  - Stage 3 tools: unit economics (store summary, price structure, growth potential, per-product
    margin/DRR and a calculation modal with waterfall, donut and scenarios), product cards
    (completeness, content rating, quality filters and improvement hints) and reports
    (orders, products and finance downloads as CSV or XLSX).
  - Changing the shared header filter refreshes every dependent widget and table asynchronously
    through the cabinet JSON APIs without a full page reload.
- **Orders section** at `/orders` with four KPI cards (Orders, Revenue, Average order,
  Cancelled / returned) backed by `GET /api/orders/insights`, and an async table backed by
  `GET /api/orders`: all sorting,
  status filter, search by order/customer/product, pagination, active-filter chips, skeletons,
  error + retry state, URL state via `history.pushState`, and a footer page-size selector
  (`10`, `30`, `50`, `100`, `500`) matching the other cabinet tables. Marketplace and period come
  from the shared header filter.
- **Localization** — English and Russian UI, including auth, landing, overview, products, advertising,
  stocks, prices, reviews, alerts, finance, unit economics, product cards, reports, orders table,
  validation messages, dates via Carbon, and numbers/currencies via `NumberFormatter`.
  Use the language switcher in the profile menu or the compact switcher on the landing/auth pages.
  The choice is stored in the session and a one-year `locale` cookie.
- **Profile** — edit name and an optional profile avatar. Email, phone and INN are set at
  registration and shown read-only. Store settings moved to the Stores module and store avatars are
  no longer supported. Validation is server-side and the form uses `x-ui.field` components.
- **Product costs** — effective-dated manual cost of goods per store and SKU. A new cost starts
  from the selected date; historical orders use the version that was effective on their order date.
  Cost is editable inline in the Products table, importable from a protected XLSX template (only
  the “New cost” and “Effective from” columns are read; other columns are ignored) and shown
  read-only on Prices. The Products page also exposes a missing-cost filter, a missing-only
  template and a cost history page. Manual costs survive Ozon catalog syncs and drive margin, unit
  economics, product-card checks and reports.
- **Demo data** — the Demo Seller account remains; its old Nordic Home demo store was removed and
  replaced with the mock Ozon API store «Хозтовары» (100 household products, activity for the last
  week). New accounts and stores start empty; new non-Ozon stores use `none` and new Ozon stores
  use API data. The legacy `demo` source and `DemoDataService` remain only for
  compatibility/tests; the demo-store admin settings were removed. The
  `demo:append-orders` command targets demo-source stores only and never API stores.
- **myPolka branding** — the lowercase `my.polka` wordmark for light/dark themes, a p-dot mark,
  SVG/ICO favicons and an Apple touch icon in `public/`; the wordmark has no tile icon and its
  dot marks the interface accent. Brand colors and marketplace accents live in config and CSS tokens.
- **Dark / light theme** on the landing page, auth pages, dashboard, and profile. The preference is
  remembered in `localStorage`.
- **Interface accent** — five palettes (default, green, blue, purple, red) apply across the landing,
  auth pages and seller cabinet. The choice is remembered in `localStorage` and carried between pages.
- **Docker / Laravel Sail** with MySQL, Redis, and Mailpit; Vite is configured for access from the host.

## Roadmap

1. **Stage 1 — closed:** overview, orders, products, stocks, finance.
2. **Stage 2 — closed:** advertising, prices, reviews, alerts.
3. **Stage 3 — closed:** unit economics, product cards, reports.
4. **Stage 4 — closed:** Ozon Seller API integration. Stage 4.0 closes the sync foundation
   (queue/scheduler, sync runs/errors, Performance token check, retries and rate limits), Stage
   4.1 adds catalog, prices, stocks and their snapshots, and Stage 4.2 adds FBS/FBO postings,
   returns and accrual finance/balance, and Stage 4.3 adds Performance campaigns/statistics and
   advertising analytics, and Stage 4.4 adds reviews/comments/replies and real Ozon product-card
   quality, and Stage 4.5 adds stock history, real Ozon alerts and sync operations.
   Wildberries integration is implemented in the app (Stage 5) on top of the `mock-wb` Stage 4
   mock: connection check, catalog/prices/stocks/orders/returns/finance/advertising/reviews/
   ratings sync, operations and all cabinet pages. Yandex integration, production hardening and
   tariffs/subscriptions on top of the `StoreLimit` hook remain. Stage 8.0–8.4 are closed:
   business settings and subscription plans are seeded in MySQL, new registrations get a
   14-day trial, existing accounts were backfilled with standard for one month and store/
   marketplace/product limits follow the current plan, and expired accounts are limited to two
   visible products; public pricing, the profile subscription card and the plan selection page
   are implemented. Admin settings and payment provider integration remain.

See [ROADMAP.md](ROADMAP.md) for the detailed stage checklist.

## Pages

| URL | Access | Description |
| --- | --- | --- |
| `/` | Guest | Landing page |
| `/login` | Guest | Sign in |
| `/register` | Guest | Create seller account |
| `/forgot-password` | Guest | Request a password reset link |
| `/reset-password/{token}` | Guest | Choose a new password |
| `/dashboard` | Auth | Async seller overview with KPI cards, chart, attention signals and widget board |
| `/orders` | Auth | Full orders section: KPI cards, search, sort, status filter, pagination and page-size |
| `/products` | Auth | Async product catalog: summaries, channel donut, filters, sorting and pagination |
| `/advertising` | Auth | Campaign spend, revenue, DRR, top campaigns, filters and campaign-detail modal |
| `/stocks` | Auth | Async stock page: stock summaries, channel donut, warehouse filter and table |
| `/prices` | Auth | Current prices, period changes, price-history modal and channel donut |
| `/reviews` | Auth | Review summary, rating distribution, answer filters and reply modal |
| `/alerts` | Auth | Alert severity/type/status filters, open/resolved workflow and resolve modal |
| `/finance` | Auth | Async finance ledger: summary cards, operation structure and filters |
| `/unit-economics` | Auth | Unit economics: price structure, growth potential, product profitability table and calculation modal |
| `/product-cards` | Auth | Product cards: completeness, content rating, quality filters and improvement review |
| `/reports` | Auth | Orders, products and finance reports with CSV/XLSX downloads |
| `/stores` | Auth | Store management: create, edit, switch/All stores, delete and inspect account stores |
| `/plans` | Auth | Subscription plans: monthly/annual prices, immediate activation and extension without payment |
| `/admin/login` | Guest | Separate administrator sign-in |
| `/admin` | Admin | Administrator dashboard: account, store, subscription and sync-error metrics |
| `/admin/users` | Admin | Seller users list, search, filters and account cards |
| `/admin/stores` | Admin | Stores list, connection diagnostics and Ozon operation actions |
| `/admin/plans` | Admin | Public plan CRUD: prices, limits and visibility |
| `/admin/subscriptions` | Admin | Subscriptions list and manual subscription management |
| `/admin/settings` | Admin | Grouped business settings with validation and config reset |
| `/admin/sync` | Admin | Global Ozon sync monitor, runs, errors and retry links |
| `/admin/system` | Admin | System health: app, DB, queue, scheduler, storage and failed jobs |
| `/admin/cache` | Admin | Redis cache usage by store and type, TTL controls, full and per-store reset |
| `/admin/admins` | Admin | Administrator accounts, roles, passwords and access |
| `/admin/audit` | Admin | Audit log with filters and detailed changes |
| `/stores/{store}/operations` | Auth | Ozon sync operations: diagnostics, runs, errors, retry and reconciliation |
| `/sync` | Auth | All-stores Ozon sync overview: latest runs and errors per store |
| `POST /stores/{store}/sync-runs/{run}/retry` | Auth | Retry a failed or partial sync run |
| `POST /stores/{store}/reconcile` | Auth | Queue a full reconciliation for a selected sync type |
| `/profile` | Auth | Account profile, name and profile avatar; phone, email and INN are read-only |
| `/api/cabinet/overview` | Auth (JSON) | Filtered overview: KPI metrics, chart series and all widget data; `marketplace`, `period` |
| `/api/cabinet/products` | Auth (JSON) | Product catalog table; `marketplace`, `period`, `search`, `status`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/products/insights` | Auth (JSON) | Product summary cards and channel donut; `marketplace`, `period` |
| `PATCH /api/cabinet/products/cost` | Auth (JSON) | Save one manual product cost version effective today; `sku`, `cost`; requires a selected store |
| `/products/costs/history` | Auth | Effective-dated cost versions for the active store |
| `/products/costs/template` | Auth | Download the cost XLSX template for the active store (`missing=1` for missing costs) |
| `/products/costs/import` | Auth | Parse and preview a cost XLSX upload (protected template, cost and effective-date columns) |
| `/products/costs/import/confirm` | Auth | Apply the previewed cost import |
| `/products/costs/import/cancel` | Auth | Discard the previewed cost import |
| `/api/cabinet/advertising` | Auth (JSON) | Campaign table; `marketplace`, `period`, `search`, `status`, `type`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/advertising/insights` | Auth (JSON) | Advertising summary cards and top campaigns; `marketplace`, `period` |
| `/api/cabinet/advertising/{campaign}` | Auth (JSON) | Campaign detail, daily series and SVG chart data; `marketplace`, `period` |
| `/api/cabinet/stocks` | Auth (JSON) | Stock table; `marketplace`, `period`, `search`, `warehouse`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/stocks/insights` | Auth (JSON) | Stock summary cards and channel donut; `marketplace`, `period` |
| `/api/cabinet/stocks/{listing}/history` | Auth (JSON) | Warehouse stock history; `warehouse`, `scheme`, `period` |
| `/api/cabinet/prices` | Auth (JSON) | Price table; `marketplace`, `period`, `search`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/prices/insights` | Auth (JSON) | Current-price cards and channel donut; `marketplace`, `period` |
| `/api/cabinet/prices/{listing}/history` | Auth (JSON) | Price history chart and recent points; `period` |
| `/api/cabinet/reviews` | Auth (JSON) | Review table; `marketplace`, `period`, `search`, `rating`, `answered`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/reviews/insights` | Auth (JSON) | Review cards and rating distribution; `marketplace`, `period` |
| `POST /api/cabinet/reviews/{review}/reply` | Auth (JSON) | Reply to a review (Ozon API for Ozon stores; demo session for demo stores) |
| `/api/cabinet/alerts` | Auth (JSON) | Alert table; `marketplace`, `period`, `search`, `severity`, `type`, `status`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/alerts/insights` | Auth (JSON) | Alert severity/open/resolved cards; `marketplace`, `period` |
| `POST /api/cabinet/alerts/{alert}/resolve` | Auth (JSON) | Mark an alert resolved (persisted for Ozon; demo session for demo stores) |
| `/api/cabinet/counters` | Auth (JSON) | Unanswered reviews and open alerts for the current filter; `marketplace`, `period` |
| `/api/cabinet/finance` | Auth (JSON) | Finance ledger table; `marketplace`, `period`, `search`, `type`, `store`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/finance/insights` | Auth (JSON) | Finance summary cards and operation-structure donut; `marketplace`, `period` |
| `/api/cabinet/unit-economics` | Auth (JSON) | Unit economics table; `marketplace`, `period`, `search`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/unit-economics/insights` | Auth (JSON) | Store cards, price structure and growth potential; `marketplace`, `period` |
| `/api/cabinet/unit-economics/{listing}` | Auth (JSON) | Product cost structure, waterfall and scenarios; `marketplace`, `period` |
| `/api/cabinet/product-cards` | Auth (JSON) | Product card quality table; `marketplace`, `period`, `search`, `status`, `missing`, `sort`, `dir`, `page`, `per_page` |
| `/api/cabinet/product-cards/insights` | Auth (JSON) | Product card summary and quality donut; `marketplace`, `period` |
| `/api/cabinet/product-cards/{listing}` | Auth (JSON) | Card checklist, hints and content metadata; `marketplace` |
| `/api/cabinet/reports/insights` | Auth (JSON) | Report counts and last-export timestamps; `marketplace`, `period` |
| `/api/orders/insights` | Auth (JSON) | Orders KPI cards: orders, revenue, average order and cancelled/returned; `marketplace`, `period` |
| `/api/orders` | Auth (JSON) | Seller orders: `search`, `sort`, `dir`, `page`, `per_page`, `status`, `marketplace`, `period` |
| `/reports/export` | Auth | Download a report: `type`, `format`, `marketplace`, `period` |
| `/locale/{locale}` | Guest/Auth | Switch UI language (`en` or `ru`) |

Legacy TailAdmin URLs `/signin` and `/signup` redirect to `/login` and `/register`.

The orders API accepts only whitelisted values:

- `sort`: `date`, `number`, `marketplace`, `total`, `status`
- `dir`: `asc`, `desc`
- `page`: positive integer (pages past the end are clamped to the last page)
- `per_page`: `10`, `30`, `50`, `100`, `500` (default `10`)
- `search`: order number, customer name, product name or SKU (max 100 characters)
- `status`: `processing`, `shipped`, `delivered`, `cancelled`, `returned`
- `marketplace`: `wildberries`, `ozon`, `yandex_market`
- `period`: `1d`, `7d`, `14d`, `month`, `quarter`, `90d`, `year` (optional; defaults to `month`)

Cabinet pages use the same `marketplace` and `period` filters plus local table filters:

- Products (`/api/cabinet/products`): `search`, `status` (`active`, `out_of_stock`), `cost`
  (`missing`), and
  `sort` (`name`, `price`, `cost`, `margin`, `stock`, `status`, `revenue`, `units`)
- Advertising (`/api/cabinet/advertising`): `search`, `status` (`active`, `paused`),
  `type` (`search`, `auto`, `banner`), and `sort` (`name`, `status`, `spend`, `revenue`,
  `drr`, `ctr`, `cpc`, `orders`)
- Stocks (`/api/cabinet/stocks`): `search`, `warehouse` (seller warehouse IDs such as `ozon`), and
  `sort` (`name`, `available`, `avg_daily_sales`, `days_of_stock`, `in_transit`)
- Prices (`/api/cabinet/prices`): `search` and `sort` (`name`, `price`, `change`, `min`, `max`,
  `updated`)
- Reviews (`/api/cabinet/reviews`): `search`, `rating` (`1`–`5`), `answered`
  (`answered`, `unanswered`), and `sort` (`name`, `date`, `rating`, `status`)
- Alerts (`/api/cabinet/alerts`): `search`, `severity` (`info`, `warning`, `critical`), `type`
  (`stock_low`, `ad_drr`, `review_unanswered`, `price_drop`, `sync_error`), `status`
  (`open`, `resolved`), and `sort` (`title`, `severity`, `type`, `created_at`, `status`)
- Finance (`/api/cabinet/finance`): `search`, `type` (`sale`, `commission`, `logistics`, `storage`,
  `refund`, `penalty`, `payout`, `adjustment`), `store` (seller account IDs), and
  `sort` (`date`, `amount`, `type`)
- Unit economics (`/api/cabinet/unit-economics`): `search` and `sort` (`name`, `price`, `units`,
  `revenue`, `profit`, `margin`, `drr`, `profit_per_unit`)
- Product cards (`/api/cabinet/product-cards`): `search`, `status` (`good`, `average`, `bad`),
  `missing` (card checklist key), and `sort` (`name`, `completeness`, `rating`, `issues`)

All cabinet tables validate `dir` (`asc`, `desc`), positive `page`, and `per_page`
(`10`, `30`, `50`, `100`, `500`; default `10`); pages past the end are clamped to the last page.
Insights endpoints accept only `marketplace` and `period`, so local table filters do not change
the summary cards and donut.

Rolling windows (`1d`, `7d`, `14d`, `90d`) include today. Calendar presets (`month`, `quarter`, `year`)
run from the start of the current calendar period through today. The `1d` preset uses the current
day and the dashboard revenue chart switches to 24 hourly buckets (current and previous day). All data is scoped to the
authenticated account. The store filter can select one store or All stores. A single-store
selection follows that store's marketplace; All stores aggregates every owned store and exposes
all marketplace filters. Legacy stores with no marketplace keep all channels until edited.

Store management pages are server-rendered; the operations runs/errors tables are loaded from
authenticated JSON endpoints:

- `GET /stores` — stores of the current account;
- `GET /stores/create`, `POST /stores` — create an empty store;
- `GET /stores/{store}/edit`, `PATCH /stores/{store}` — store identity, API key and Client ID;
- `POST /stores/{store}/activate` — switch the active store and return to the current page;
- `POST /stores/activate-all` — select All stores and return to the current page;
- `DELETE /stores/{store}` — remove a non-last store (its orders and data are deleted too).

Store creation requires exactly one marketplace; the “All marketplaces” option is not offered.
After creation the marketplace and store name are locked. For an Ozon store the name comes from
the API company name and is refreshed by a successful connection check. API key/Client ID are
stored for future marketplace integration (the API key is encrypted at rest). The form shows only
connection fields required by the selected marketplace (Client ID for Ozon; API key for all
three). Store avatars are not editable or shown; the profile avatar remains editable. Profile
email is read-only and cannot be changed after registration.

Store and marketplace limits follow the current subscription plan: trial `1/1`, start `1/1`,
standard `2/2` and pro `10 stores / 3 marketplaces`. A manual `users.store_limit` still
overrides the store limit; accounts without a subscription fall back to
`config('stores.default_limit')` and no marketplace cap.

Business settings live in the `settings` table and are overlaid on runtime config at boot by
`SettingsServiceProvider`. Groups: `marketplaces`, `stores`, `ozon`, `cabinet` and
`subscription`. Config files keep the defaults and seed initial rows; infrastructure secrets
(`APP_KEY`, DB, mail, queue, filesystem) remain in `.env`. Subscription plans are stored in
`subscription_plans`; the seeded hidden `trial` plan and the public `start`, `standard` and
`pro` plans are the base for the Stage 8 subscription layer.

Product visibility follows the active plan (`max_products`) and, for expired accounts, the
configured two-product teaser. Locked products stay in the database: catalog, orders, finance,
reviews and reports are scoped server-side, while table APIs return `allowed_count`,
`locked_count` and `total_products`; the table shell renders a blurred locked-products preview.
Trial accounts are not product-limited.

For legacy demo-source stores, append a different random 100–500 orders to every demo store
(continued order numbering, dates up to today):

```bash
./vendor/bin/sail artisan demo:append-orders
```

Options `--min` and `--max` adjust the per-store range.

## Reports

`/reports` exports three report types for the current period and marketplace/store selection:

- **Orders** — order number, status, date, amount, marketplace, store, customer and item count;
- **Products** — current catalog with SKU, price, cost, margin, stock and category;
- **Finance** — ledger operations with document, date, type, description, amount, store and
  marketplace.

Each report can be downloaded as CSV (UTF-8 with BOM, `;` separator) or XLSX. XLSX files are
generated by the dependency-free `App\Support\Export\XlsxWriter`.

## Demo account

```text
Email:    demo@mypolka.test
Phone:    +7 999 000-00-01
INN:      123456789012
Password: password
```

Registration creates an empty account and redirects to store creation; the dashboard becomes
available after the first store is created.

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
- Laravel Sail / Docker Compose with a database queue worker and scheduler services
- Blade + Alpine.js (no React/Vue/Livewire)
- Tailwind CSS v4 via `@tailwindcss/vite`
- ApexCharts (already bundled by TailAdmin)
- Vite 7
- Python 3.12 standard library (in the Sail image) for the standalone Ozon mock API container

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
the containers (after `.env` is present). It starts the app, MySQL, Redis, Mailpit, the mock Ozon and
Wildberries APIs, the queue worker and the scheduler. The scheduler runs `ozon:sync-dispatch` and
`wb:sync-dispatch` every minute.
`docker compose up -d` works as well once the Sail binary and environment are in place.

## Environment notes

- `APP_NAME=myPolka`; the mail sender defaults to `noreply@mypolka.test`.
- `DB_HOST=mysql` (container service name, not `127.0.0.1`).
- Ports published to the host by `docker-compose.yml`: app `80`, Vite `5173`, MySQL `3306`,
  Redis `6379`, Mailpit `1025` and `8025`, mock Ozon `8090`, mock Wildberries `8092`.
- `WWWUSER` / `WWWGROUP` can be adjusted in `.env` if your host user differs.
- `CACHE_STORE=redis`, `SESSION_DRIVER=redis` and `QUEUE_CONNECTION=redis` are the `.env.example`
  defaults. The cache store uses a separate Redis database from sessions (`REDIS_CACHE_DB=1`), so
  clearing the cache does not sign users out or drop queued jobs. The cache TTLs and the global
  cache switch are under `/admin/cache` (or `cabinet.cache.*` in the cabinet settings group).
- The `queue` service runs `php artisan queue:work`, the `scheduler` service runs
  `php artisan schedule:work`, and `DB_QUEUE_RETRY_AFTER` must stay above the worker timeout.
- Profile avatars are stored on the `public` disk (`storage/app/public/avatars`). Run
  `sail artisan storage:link` once after cloning. Legacy store-avatar files are not editable or
  shown.
- `STORES_DEFAULT_LIMIT` is an optional fallback for the number of stores per account
  (`null`/unset means unlimited). A future subscription layer can set `users.store_limit` per
  account instead of changing the default.
- `SUBSCRIPTION_TRIAL_DAYS`, `SUBSCRIPTION_EXPIRED_VISIBLE_PRODUCTS` and
  `SUBSCRIPTION_ANNUAL_DISCOUNT_PERCENT` seed the initial subscription settings; after the
  settings table is seeded, the database values are authoritative.
- `OZON_SELLER_API_URL` and `OZON_PERFORMANCE_API_URL` default to the local `mock-ozon` service
  in `.env.example`. Use `https://api-seller.ozon.ru` and `https://api-performance.ozon.ru` for a
  real Ozon account.

## Ozon mock API (Stage 4 QA)

`docker-compose.yml` includes a standalone `mock-ozon` service for developing the Ozon
integration without a real seller account. It runs on the existing Sail app image (which includes
Python 3.12) and uses its own SQLite database in the
`mock-ozon-data` volume and three isolated test stores: Nordic Home Mock with 100 products and 50
orders per day since 01.07.2026, AutoDrive Mock with 40 automotive products and 1–10 orders per
day since 01.10.2026, and Хозтовары with 100 household products and last-week activity from
25.12.2026. Each store has its own credentials, FBS/FBO postings, returns, finances, reviews and
advertising campaigns. The volume persists across container restarts; use the explicit reset
endpoint only when a fresh dataset is needed.

- Inside the Sail network: `http://mock-ozon:8090`
- From the host: `http://localhost:8090` (or `FORWARD_MOCK_OZON_PORT` when 8090 is occupied)
- Seller API credentials: Nordic Home `Client-Id: 1000001`, `Api-Key: mock-ozon-api-key`;
  AutoDrive `Client-Id: 1000002`, `Api-Key: mock-ozon-auto-api-key`;
  Хозтовары `Client-Id: 1000003`, `Api-Key: mock-ozon-household-api-key`
- Performance API credentials and endpoint list: [mock-ozon/README.md](mock-ozon/README.md)
- Integration specification: [docs/ozon-integration-spec.md](docs/ozon-integration-spec.md)
- Manual catalog sync: `./vendor/bin/sail artisan ozon:sync-catalog {store?}` queues a run for
  every connected Ozon store (or one store id); the queue worker performs the sync.
- Scheduled sync: the scheduler runs `ozon:sync-dispatch` every minute and queues due catalog
  runs (daily by default, `OZON_SYNC_CATALOG_MINUTES`), prices and stocks (hourly by default,
  `OZON_SYNC_PRICES_MINUTES` / `OZON_SYNC_STOCKS_MINUTES`), orders (every 15 minutes,
  `OZON_SYNC_ORDERS_MINUTES`), returns (every 30 minutes, `OZON_SYNC_RETURNS_MINUTES`) and finance
  (hourly, `OZON_SYNC_FINANCE_MINUTES`). Lookback windows are configured with
  `OZON_SYNC_*_LOOKBACK_DAYS`. Advertising runs hourly (`OZON_SYNC_ADVERTISING_MINUTES`), requests
  reports in at most 62-day windows and polls them with `OZON_PERFORMANCE_REPORT_*`. Reviews run
  hourly (`OZON_SYNC_REVIEWS_MINUTES`) and refresh comments/answers on the same schedule. Full
  reconciliation runs weekly by default (`OZON_SYNC_RECONCILIATION_MINUTES`) and can be queued
  for a chosen type from the store operations page.
- Sync runs and method errors are stored in `sync_runs` and `sync_errors`; retries, backoff and
  per-store rate limits are configured under `OZON_SYNC_*` / `OZON_RATE_LIMIT_*`. Method errors
  are classified (`credentials`, `permission`, `subscription`, `rate_limit`, `server`, `network`,
  `request`, `unknown`). The `/stores/{store}/operations` page shows role-method and review API
  diagnostics, recent runs and errors, manual retry and reconciliation.
- Health check: `GET /__mock/health`
- Reset test database: `POST /__mock/reset` or `docker compose exec mock-ozon python3 seed.py --reset`
- Mock activity extends automatically to the current date: missing days add postings, finance
  accruals and campaign statistics without adding products, returns or reviews. Manual extension:
  `POST /__mock/extend` or `docker compose exec mock-ozon python3 seed.py --extend`.

The app’s Ozon connection check (`/v1/roles`, `/v1/seller/info`, and when Performance credentials
are present the Performance token plus campaign list), the queued catalog sync
(`/v3/product/list`, `/v3/product/info/list`, `/v4/product/info/attributes`,
`/v1/product/info/description`, `/v1/product/rating-by-sku`, category tree), the price/stock sync
(`/v5/product/info/prices`, `/v4/product/info/stocks`,
`/v2/product/info/stocks-by-warehouse/fbs`, `/v1/product/info/stocks-by-warehouse/fbo`,
`/v1/analytics/stocks`), postings (`/v4/posting/fbs/list`, `/v3/posting/fbo/list`), returns
(`/v1/returns/list`), accrual finance (`/v1/finance/accrual/types`, `/by-day`, `/postings`,
`/v1/finance/balance`), reviews (`/v2/review/list`, `/v1/review/comment/list`,
`/v1/review/comment/create`), Performance token/campaign/statistics/report endpoints and the
sync foundation use this mock when the Ozon base URLs point to it.
The mock is treated as the production API during Stage 4 development; it models the methods
required by the current integration specification and is intended for local development, browser
QA and parser tests.

## Wildberries mock API (Stage 4 advertising, feedbacks and item rating)

`docker-compose.yml` includes a standalone `mock-wb` service for developing the Wildberries
integration. It runs on the Sail app image (Python 3.12) and uses its own SQLite database in the
`mock-wb-data` volume. Stage 4 provides multiple WB domain hosts, JWT tokens with
WB category/type/read-only claims, two test profiles, Content API, prices, FBS/FBO stocks,
FBS orders, order-feed, finance v1, balance, returns, advertising, feedbacks and item-rating.
The first profile `WB Home Mock` has 100 cards, 100 prices, warehouses and stocks, 659 orders in
the order feed (472 FBS), 34 finance reports, 85 return claims, 4 ad campaigns, 1 080 ad-stat
rows, 200 feedbacks, 100 item ratings and a seller balance.

- Inside the Sail network: per-domain host aliases `content-api.wb-mock.test`, `marketplace-api.wb-mock.test`, `finance-api.wb-mock.test` and others; service name `mock-wb:8090`
- From the host: `http://localhost:8092` (or `FORWARD_MOCK_WB_PORT`); API calls set the `Host` header
- Profiles: `WB Home Mock` (Personal token, read/write, full category set needed by the app) and `WB Limited Mock` (read-only Base token without Analytics/Finance, plus an expired token)
- Show seeded tokens: `docker compose exec mock-wb python3 seed.py --show-tokens`
- Health: `GET /__mock/health`; reset: `POST /__mock/reset`
- Stage 4 methods: Content, prices, stocks, FBS orders/list/status, order-feed, finance v1 reports/details, balance, buyer return claims, advertising campaigns/statistics/budgets/balance, feedbacks/counts/archive/replies and item-rating
- Hosts, token format, credentials and tests: [mock-wb/README.md](mock-wb/README.md)

Stage 4 fills the `WB Home Mock` advertising campaigns/statistics, feedbacks and item-rating in
addition to the Stage 3 order/finance/return activity. `WB Limited Mock` intentionally has empty
content/prices/marketplace data and no Analytics/Finance/Returns/Promotion/Feedbacks.

## Wildberries app integration (Stage 5)

The app now connects Wildberries stores as real data sources:

- store form uses the API token only (no Client ID), `data_source = wb`;
- connection check calls `/ping` and `/api/v1/seller-info`, decodes JWT categories from `s` and
  expiry from `exp`;
- sync types: catalog, prices, stocks, orders, returns, finance, advertising, reviews, ratings;
- queue/scheduler: `wb:sync-dispatch` every minute, `wb:sync-catalog` for a catalog run;
- WB rows use the existing products, prices, stocks, orders, returns, finance, advertising and
  reviews tables with `marketplace = wildberries`;
- cabinet pages, store operations, admin store card and sync monitor support WB;
- local base URLs point at mock-wb through `WB_*_API_URL`; production defaults use WB domains.

See [docs/wb-integration-spec.md](docs/wb-integration-spec.md).

## Tests

```bash
./vendor/bin/sail artisan test
```

The mock Ozon and Wildberries services have their own Python test suites:

```bash
python3 -m unittest discover -s mock-ozon/tests -v
python3 -m unittest discover -s mock-wb/tests -v
```

Ozon feature coverage includes connection checks (Seller + Performance token/campaigns), queued
catalog dispatch, price/stock sync and snapshots, Ozon Prices/Stocks API rows, history, sync
retries/backoff, `Retry-After`, per-store rate limiting, orders/returns/finance sync and accrual
ledger rows, Performance campaign/statistics sync and CSV/ZIP reports, scheduler due logic,
reviews/comments/replies and subscription-unavailable handling, Ozon product-card quality rules,
Ozon stock history and real alert sources, persistent Ozon alert resolutions, error
classification, role-method diagnostics, operation retry/reconciliation, duplicate-run
protection and sync status UI.

Wildberries feature coverage includes JWT category/expiry connection checks, catalog, prices,
stocks, order-feed/FBS merging, returns, finance v1 component accruals and balance, advertising
campaigns/statistics, reviews with replies, item ratings, dispatcher/runner/scheduler and
store-connection sync flows. Mixed Ozon + WB all-stores coverage verifies products, prices,
stocks, orders, finance, reviews, advertising, unit economics, reports, source filters, CSV
exports, admin WB store cards/actions and marketplace-scoped sync-error alerts. The WB mock
suite also guards against future-dated order-feed timestamps.

The suite uses Laravel's testing environment with in-memory SQLite (as configured in `phpunit.xml`),
so it does not touch the MySQL database. It covers registration (email/phone/INN uniqueness and
no-store onboarding), email and phone login/logout, password reset,
the async overview shell and API (period ranges, marketplace filtering, previous-period comparison,
KPI and widget payloads, low-stock attention and tenant isolation), the products, stocks,
finance, advertising, prices, reviews and alerts pages and JSON APIs (local filters, search,
sorting, pagination, validation, stock summary math, finance ledger consistency, returned-order
refunds, demo reply/resolve mutations and localization), the stage 3 tools (unit-economics
summary/rows/detail, product-card quality filters and review data, report insights, CSV headers
and a readable XLSX worksheet), the period resolver, the orders
page/API (search, page sizes, sorting, filters, KPI cards and tenant isolation), multi-store accounts
(store CRUD, one-marketplace validation, All stores aggregation, store limits, API connection
fields and marketplace-specific field visibility, active-store scoping and ownership, including
All stores aggregation of real Ozon/WB-source stores), demo
order appending, one-heading page rendering, localization (session/cookie switching and Russian
copy), marketplace color consistency, p-dot favicon assets, and profile updates including
read-only email/phone/INN, name and profile-avatar upload/removal. Settings coverage verifies
the seeded business settings, subscription plans, runtime config overlay and marketplace
disabling. Subscription coverage verifies registration trials, existing-account backfill,
plan activation/extension/switching, plan-aware store/marketplace limits, product caps,
stable-ID expiry teasers, API redaction, expired-mode scoping, public pricing, the profile
subscription card and plan activation/extension without payment, plus the separate admin guard,
admin role foundation, audited login/logout, admin dashboard, admin users/stores management,
blocking, store limits, Ozon admin actions, plan CRUD, manual subscription management and
grouped business settings, global sync/system health monitoring, administrator management,
audit log, seller impersonation and the Redis cache dashboard with per-store usage and reset.

## Project structure (highlights)

```text
mock-ozon/
├── server.py                                 # Ozon-compatible HTTP API
├── db.py                                     # SQLite schema, seed and test store
├── seed.py                                   # DB initialize/reset CLI
├── tests/test_api.py                         # Mock API smoke tests
└── README.md                                 # Credentials, methods and reset instructions

mock-wb/
├── server.py                                 # WB-compatible HTTP API and host routing
├── db.py                                     # SQLite schema, JWT tokens, profiles and seed
├── seed_data.py                              # WB Home catalog, prices and warehouse fixtures
├── seed_activity.py                          # WB Home orders, finance and return activity
├── seed_engagement.py                        # WB Home ads, feedbacks and item-rating fixtures
├── seed.py                                   # DB initialize/reset/token CLI
├── tests/test_api.py                         # Stage 4 mock API smoke tests
└── README.md                                 # Hosts, profiles and token instructions

app/
├── Console/Commands/AppendDemoOrders.php     # demo:append-orders for demo-source stores only
├── Console/Commands/OzonSyncDispatch.php     # ozon:sync-dispatch scheduler entry point
├── Console/Commands/WbSyncDispatch.php       # wb:sync-dispatch scheduler entry point
├── Jobs/RunOzonSync.php                      # queued Ozon sync runner
├── Jobs/RunWbSync.php                        # queued WB sync runner
├── Http/Controllers/Api/OrderController.php  # async orders endpoint
├── Http/Controllers/Api/Cabinet/             # overview, products, stocks, finance, stage 2 and stage 3 JSON APIs
├── Http/Controllers/Auth/                    # session auth + password reset controllers
├── Http/Controllers/DashboardController.php
├── Http/Controllers/FinanceController.php
├── Http/Controllers/LocaleController.php
├── Http/Controllers/OrdersController.php
├── Http/Controllers/ProfileController.php
├── Http/Controllers/ProductsController.php
├── Http/Controllers/ProductCardsController.php
├── Http/Controllers/ReportsController.php
├── Http/Controllers/ReportExportController.php  # CSV/XLSX report downloads
├── Http/Controllers/StoreController.php      # account-level store module
├── Http/Controllers/StocksController.php
├── Http/Controllers/UnitEconomicsController.php
├── Http/Middleware/SetLocale.php
├── Http/Middleware/EnsureStoreExists.php      # redirects users without a store to onboarding
├── Http/Requests/                            # auth/profile, cabinet filter, table index and stock history requests
├── Models/                                   # User, Seller (store), Product, snapshots, Order, OrderItem, MarketplaceReturn, FinanceAccrual, FinanceBalance, FinanceAccrualType, AdCampaign, AdCampaignStat, MarketplaceReview, MarketplaceReviewComment, AlertResolution, SyncRun, SyncError
├── Services/Cabinet/                         # per-store fixtures, analytics, finance, overview, marketing and stage 3 tools
├── Services/Media/                           # profile-avatar storage and cleanup
├── Services/Ozon/                            # clients, connection check, catalog/price/stock/order/return/finance/advertising/reviews sync, operations diagnostics, dispatcher/runner/scheduler
├── Services/Sync/SyncRecorder.php            # sync progress, classified errors and status persistence
├── Services/Orders/                          # orders table presenter and KPI summary
├── Services/Stores/                          # active/all-stores context and per-account limit
├── Services/DemoDataService.php              # legacy/test demo-source workspace generator
└── Support/
    ├── Cabinet/                              # periods, enums and table sort/pagination helpers
    ├── Sync/                                 # SyncErrorCategory classifier
    ├── Export/XlsxWriter.php                 # dependency-free XLSX writer
    ├── PhoneNumber.php                       # normalization and display of phone numbers
    └── Format.php                            # locale-aware number/currency/date formatting

config/
├── app.php                                   # available_locales
├── marketplaces.php                          # labels, brand colors, dot classes
├── ozon.php                                  # Seller/Performance URLs, timeouts, sync/retry/rate-limit config
├── stores.php                                # store limit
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
├── pages/advertising.blade.php
├── pages/prices.blade.php
├── pages/reviews.blade.php
├── pages/alerts.blade.php
├── pages/stores/                              # store module list + create/edit form
├── pages/profile.blade.php
├── components/locale-switcher.blade.php
├── components/brand/                         # myPolka logo + mark
├── components/cabinet/                       # table-shell, insights, summaries and detail dialogs
├── components/header/store-switcher.blade.php
└── components/main/
    ├── auth/shell.blade.php
    ├── landing/hero-preview.blade.php
    └── dashboard/seller/                     # overview widgets, chart shell and async orders table

resources/js/components/
├── cabinet-insights.js                       # Alpine async summary cards/donut
├── cabinet-overview.js                       # Alpine async overview board
├── cabinet-summary.js                        # Alpine async page-specific summaries
├── cabinet-table.js                          # Alpine async products/stocks/finance tables
├── chart/dashboard/seller-overview-chart.js  # revenue/net profit line chart
├── chart/dashboard/seller-marketplaces.js
├── advertising-detail-dialog.js
├── price-history-dialog.js
├── review-reply-dialog.js
├── alert-resolve-dialog.js
└── orders-table.js                           # Alpine async Orders table

public/assets/images/
├── logo/                                     # myPolka SVG logos
└── favicon/                                  # SVG, PNG, Apple touch icon
```

## Credits

Based on the free [TailAdmin Laravel](https://github.com/TailAdmin/tailadmin-laravel) template.
Keep the original `LICENSE` in mind when reusing the template.
