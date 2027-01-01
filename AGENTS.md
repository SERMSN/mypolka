# AGENTS.md — myPolka

> myPolka is a seller analytics dashboard for Wildberries, Ozon and Yandex Market.
> It is built on TailAdmin Free Laravel: Laravel 12, Blade, Tailwind CSS v4, Alpine.js, Vite and ApexCharts.

The seller cabinet now covers stage 1 (overview, orders, products, stocks, finance), stage 2
(advertising, prices, reviews, alerts), stage 3 (unit economics, product cards, reports) and
account-level multi-store management. Demo-store cabinet data is deterministic per store and
read-only; Ozon- and Wildberries-source stores read their synced catalog, postings, finance,
advertising and reviews from local tables.
Demo review replies and resolved alerts are kept in the current browser session; Ozon and WB
replies and alert resolutions are persisted locally.

## Roadmap

1. **Stage 1 — closed:** overview, orders, products, stocks, finance.
2. **Stage 2 — closed:** advertising, prices, reviews, alerts.
3. **Stage 3 — closed:** unit economics, product cards, reports.
4. **Stage 4.0 — closed:** Ozon connection/Performance check, queue/scheduler, sync runs/errors,
   retries and rate limiting. **Stage 4.1 — closed:** catalog, prices, stocks, price/stock
   snapshots, real Prices/Stocks pages. **Stage 4.2 — closed:** FBS/FBO postings, returns,
   accrual finance and balance, real Orders/Finance/Dashboard/Unit Economics data. **Stage 4.3 —**
   closed: Performance campaigns/statistics, real Advertising and actual ad spend. **Stage 4.4 —**
   closed: reviews/comments/replies and real Ozon product-card quality. **Stage 4.5 —** closed:
   stock history, real Ozon alerts and sync operations. Stage 4 for Ozon is closed; then
   Stage 8.0–8.4 are closed: DB-backed business settings, seeded subscription plans,
   trial creation, existing-account backfill, subscription lifecycle and store/marketplace
   limits, product limits, expired mode and subscription UI. Remaining Stage 8 work is admin
   settings; payment provider integration is a future phase. Wildberries integration is
   implemented (Stage 5) on top of the `mock-wb` Stage 4 mock: connection, catalog, prices,
   stocks, orders, returns, finance, advertising, reviews, ratings, operations and cabinet pages.
   Yandex integration and production hardening remain.

## Admin panel

- **Admin 1.0 — closed:** separate `admin` guard and `admins` table, `admin_roles` with a
  seeded `super_admin` role, `admin_audit_logs`, separate `layouts/admin` TailAdmin-style
  layout, login/logout, `admin:create` command and the read-only admin dashboard.
- Admin routes live under `/admin`; the admin guard is separate from the seller `web` guard.
  Admin UI defaults to Russian (`config/admin.php`), while admin translations exist in both
  ru and en.
- **Admin 1.1 — closed:** seller users list/search/filters, user card with subscription and
  usage, manual store limit override, block/unblock with login protection and audit, stores
  list/search/filters, store card with read-only API credentials, API diagnostics and
  check/sync/retry/reconcile actions.
- **Admin 1.2 — closed:** plans CRUD with RU/EN content, price and limit fields, visibility
  and deletion guards; subscriptions list/filters/card; manual plan assignment, switching,
  extension, end-date changes and revocation with required reasons and audit entries.
- **Admin 1.3 — closed:** grouped settings overview and search, human-readable labels,
  typed inputs, type-aware validation, config default snapshot/reset and audit entries for
  settings updates/resets.
- **Admin 1.4 — closed:** global API sync monitor with filters and retry links, scheduler
  heartbeat and system health page (app, DB, queue, cache, storage, failed jobs, last sync).
  Theme initialization now runs from a shared head partial in app, fullscreen and admin
  layouts to prevent light/dark flashes.
- **Admin 1.5 — closed:** administrator CRUD with password reset and last-super-admin/self
  protection, audit list/detail with filters and JSON changes, seller impersonation with
  cabinet banner/stop action and audit entries. The admin sidebar now has no placeholder
  sections; additional roles remain available in the role table when needed.

Keep this list and the stage sections in `README.md` in sync when the roadmap changes.
The detailed checklist lives in `ROADMAP.md`.

## Repo Map

```text
mock-ozon/                            # standalone Ozon-compatible production emulator (Python stdlib + SQLite)
├── server.py                         # Seller API + Performance API routes
├── db.py                             # schema, deterministic seed, mock store
├── seed.py                           # initialize/reset CLI
├── tests/test_api.py                 # mock API smoke tests
└── README.md                         # credentials, methods, reset

mock-wb/                              # standalone Wildberries-compatible production emulator (Stage 4)
├── server.py                         # WB domain host routing + Stage 4 API routes
├── db.py                             # schema, JWT tokens, profiles and seed
├── seed_data.py                      # WB Home catalog, prices and warehouse fixtures
├── seed_activity.py                  # WB Home orders, finance and return activity
├── seed_engagement.py                # WB Home ads, feedbacks and item-rating fixtures
├── seed.py                           # initialize/reset/show-tokens CLI
├── tests/test_api.py                 # Stage 4 mock API smoke tests
└── README.md                         # hosts, profiles, token instructions

app/
├── Console/Commands/AppendDemoOrders.php  # demo:append-orders for existing stores
├── Console/Commands/SyncOzonCatalog.php  # ozon:sync-catalog
├── Console/Commands/OzonSyncDispatch.php  # ozon:sync-dispatch scheduler entry point
├── Console/Commands/WbSyncDispatch.php   # wb:sync-dispatch scheduler entry point
├── Console/Commands/SyncWbCatalog.php    # wb:sync-catalog
├── Jobs/RunOzonSync.php                   # queued Ozon sync executor
├── Jobs/RunWbSync.php                     # queued WB sync executor
├── Helpers/MenuHelper.php              # sidebar items and inline SVG icons
├── Http/
│   ├── Controllers/                    # page controllers (dashboard, orders, products, advertising, stocks, prices, reviews, alerts, finance, unit economics, product cards, reports, stores, profile)
│   │   └── Api/Cabinet/                # JSON controllers for every cabinet section
│   ├── Middleware/SetLocale.php        # session/cookie locale resolution
│   ├── Middleware/EnsureStoreExists.php # no-store workspace onboarding guard
│   └── Requests/                       # CabinetFilterRequest base, per-table, history, store and review-reply requests
├── Models/                             # User, Seller, Product, ProductCost, snapshots, Order, OrderItem, MarketplaceReturn, FinanceAccrual, FinanceBalance, FinanceAccrualType, AdCampaign, AdCampaignStat, MarketplaceReview, MarketplaceReviewComment, AlertResolution, SyncRun, SyncError
├── Services/
│   ├── Cabinet/                        # fixtures, analytics, overview, finance, advertising, prices, reviews, alerts, counters, unit economics, product cards, reports
│   ├── Media/AvatarStore.php           # profile-avatar storage and reference-safe deletion
│   ├── Ozon/                            # Seller/Performance clients, connection checks, catalog/price/stock/order/return/finance/advertising/reviews sync, operations, dispatcher/runner/scheduler
│   ├── Wb/                              # WB client, connection, catalog/price/stock/order/return/finance/advertising/reviews/ratings sync, dispatcher/runner/scheduler
│   ├── Sync/SyncRecorder.php            # sync progress, error and status persistence
│   ├── Stores/                         # active/all-stores context and per-account store limit
│   ├── Orders/                         # orders table row presenter and KPI summary
│   └── DemoDataService.php             # demo-account workspace generator (seeder and commands)
├── Support/
│   ├── Cabinet/                        # CabinetPeriod, CabinetTable, Sparkline, CardCheck/CardQualityStatus/ReportType enums
│   ├── Sync/                           # SyncErrorCategory diagnostics enum
│   ├── Export/XlsxWriter.php           # dependency-free single-sheet XLSX writer
│   ├── Import/XlsxReader.php           # dependency-free single-sheet XLSX reader
│   ├── Format.php                      # localized numbers, money, percentages and dates
│   ├── PhoneNumber.php                 # phone normalization and display
│   └── Ui/                             # BadgeVariants, ButtonVariants, AsChild
└── View/Components/                    # class-based Blade components

config/
├── app.php                             # available_locales = ['en', 'ru']
├── marketplaces.php                    # labels, brand colors and dot classes
├── ozon.php                            # Ozon URLs, timeouts, sync, retry and rate-limit settings
├── wb.php                              # WB per-API URLs, sync, retry and reconciliation settings
├── stores.php                          # store limit configuration
└── page-meta.php                       # route <title>/<meta description> translation keys

database/
├── migrations/                         # users, sellers (stores), products, snapshots, orders/items, returns, finance accruals/balances/types, ad campaigns/stats, reviews/comments, alert resolutions, sync_runs, sync_errors
└── seeders/                            # demo seller and demo orders

lang/
├── en.json                             # TailAdmin template leftovers only
├── en/                                 # mypolka.php + framework messages
└── ru/                                 # same keys in Russian

public/
├── favicon.ico
└── assets/images/{logo,favicon}/       # myPolka brand assets

resources/
├── css/app.css                         # Tailwind v4 theme, marketplace tokens, overrides
├── js/
│   ├── app.js                          # Alpine registration and chart init
│   ├── components/                     # cabinet table/insights/summary, dialogs, orders table
│   └── ui/                             # Alpine behaviour for <x-ui.*> primitives
└── views/
    ├── layouts/                        # app, fullscreen, sidebar, header, head-meta, favicons
    ├── pages/                          # landing, auth, dashboard, orders, products, advertising, stocks, prices, reviews, alerts, finance, unit-economics, product-cards, reports, stores, profile
    └── components/
        ├── cabinet/                    # shared cabinet UI, summaries and dialogs
        ├── header/store-switcher.blade.php # account store switcher
        ├── ui/ common/ header/ svg/ brand/
        └── main/dashboard/seller/       # overview widgets

routes/web.php                          # pages, stores, auth, locale switch, seller APIs
tests/Feature/                          # Pest feature tests for auth, APIs, pages, exports, localization and brand
docs/ozon-integration-spec.md           # Stage 4 Ozon integration specification
docs/wb-integration-spec.md             # Stage 5 Wildberries integration specification
```

## Application Routes

### Pages

- `/` — landing page (guests and authenticated users).
- `/login`, `/register`, `/forgot-password`, `/reset-password/{token}` — auth flow.
- `/dashboard` — async seller overview: KPI cards, chart, attention signals and widget board.
- `/orders` — full orders section with four KPI cards, search, status filter, sorting, pagination
  and a footer page-size selector matching the other cabinet tables; Ozon stores use synced
  postings.
- `/products` — product catalog with store, units and revenue columns, plus local filters.
- `/advertising` — campaign summary, top campaigns and campaign table.
- `/stocks` — stock summary, warehouse filter and table.
- `/prices` — current prices, period changes, price history and channel donut.
- `/reviews` — review summary, rating distribution, review table and reply modal.
- `/alerts` — alert summary, filters, alert table and resolve modal.
- `/finance` — finance ledger, local filters and operation-structure donut; Ozon stores use
  accrual rows.
- `/unit-economics` — store-level price composition, growth potential, product profitability
  table and per-product calculation modal.
- `/product-cards` — card completeness, content rating, checklist/hints and quality filters.
- `/reports` — report cards for orders, products and finance with CSV/XLSX exports.
- `/stores` — account store module: list/create/edit/switch/delete stores, including “All stores”.
- `/plans` — subscription plan selection, immediate activation/extension without payment.
- `/profile` — account name and profile avatar; email, phone and INN are shown read-only
  (store settings moved to `/stores`).
- `/locale/{locale}` — switches UI language (`en` or `ru`).

### Main cabinet JSON endpoints

All are authenticated and scoped through `$request->user()->ensureSeller()`. That call may return
the synthetic all-stores scope when “All stores” is selected.

| Endpoint | Purpose |
| --- | --- |
| `GET /api/cabinet/overview` | Filtered overview with `marketplace`, `period` |
| `GET /api/cabinet/products`, `/products/insights` | Product table and summary; inline cost update: `PATCH /api/cabinet/products/cost` |
| `GET /api/cabinet/advertising`, `/advertising/insights` | Campaign table and summary; detail: `GET /advertising/{campaign}` |
| `GET /api/cabinet/stocks`, `/stocks/insights` | Stock table and summary; history: `GET /stocks/{listing}/history` |
| `GET /api/cabinet/prices`, `/prices/insights` | Price table and summary; history: `GET /prices/{listing}/history` |
| `GET /api/cabinet/reviews`, `/reviews/insights` | Review table and summary; reply: `POST /reviews/{review}/reply` |
| `GET /api/cabinet/alerts`, `/alerts/insights` | Alert table and summary; resolve: `POST /alerts/{alert}/resolve` |
| `GET /api/cabinet/finance`, `/finance/insights` | Finance ledger and summary |
| `GET /api/cabinet/unit-economics`, `/unit-economics/insights` | Unit economics table and summary; detail: `GET /unit-economics/{listing}` |
| `GET /api/cabinet/product-cards`, `/product-cards/insights` | Product-card quality table and summary; detail: `GET /product-cards/{listing}` |
| `GET /api/cabinet/reports/insights` | Report counts and last-export timestamps |
| `GET /api/cabinet/counters` | Open alerts and unanswered reviews for the current filter |
| `GET /api/orders/insights` | Order KPI cards for the selected period and marketplace |
| `GET /api/orders` | Orders table |

Page titles/descriptions are keyed in `config/page-meta.php` and rendered through
`layouts/head-meta.blade.php`.

Report exports are authenticated and tenant-scoped through `ensureSeller()`:

- `GET /reports/export?type={orders|products|finance}&format={csv|xlsx}&period=...` — downloads a
  report; CSV uses UTF-8 BOM + `;`, XLSX is generated without external dependencies.

Store management pages are server-rendered; the operations runs/errors tables use authenticated
JSON endpoints:

- `GET /stores`, `GET /stores/create`, `POST /stores`;
- `GET /stores/{store}/edit`, `PATCH /stores/{store}`;
- `POST /stores/{store}/check` (API connection check for Ozon/WB);
- `POST /stores/{store}/sync-catalog` (queues an Ozon/WB catalog sync);
- `GET /stores/{store}/operations` (sync diagnostics, runs, errors, retry and reconciliation);
- `GET /sync` (All stores API sync overview: latest runs and errors per real store; the sidebar
  links here when All stores is selected);
- `GET /api/stores/{store}/operations/runs`, `/errors` (paged/filterable/sortable operations tables);
- `POST /stores/{store}/sync-runs/{run}/retry`;
- `POST /stores/{store}/reconcile`;
- `POST /stores/{store}/activate` (session store switch);
- `POST /stores/activate-all` (aggregate all stores);
- `GET /plans`, `POST /subscription/activate`, `POST /subscription/extend` (subscription UI and
  immediate plan activation/extension; no payment provider);
- `GET /admin/login`, `POST /admin/login`, `POST /admin/logout` (separate admin guard);
- `GET /admin` (admin dashboard; requires the `admin.dashboard` permission);
- `GET /admin/users`, `GET /admin/users/{user}` and user block/unblock/store-limit actions
  (admin users view/manage permissions);
- `GET /admin/stores`, `GET /admin/stores/{store}` and Ozon/WB check/sync/retry/reconcile
  actions (admin stores view/manage permissions);
- `GET /admin/plans`, plan create/edit/update/delete actions (admin plans view/manage
  permissions);
- `GET /admin/subscriptions`, `GET /admin/subscriptions/{user}` and subscription
  assign/extend/end-date/revoke actions (admin subscriptions view/manage permissions);
- `GET /admin/settings`, `GET /admin/settings/{group}`, update and per-setting reset actions
  (admin settings view/manage permissions);
- `GET /admin/sync` (global API sync monitor and retry links; admin sync view permission);
- `GET /admin/system` (system health; admin system view permission);
- `GET /admin/admins`, create/edit/update/delete administrator actions (admin admins
  view/manage permissions);
- `GET /admin/audit`, `GET /admin/audit/{log}` (admin audit view permission);
- `POST /admin/users/{user}/impersonate`, `POST /admin/impersonation/stop`
  (admin users impersonate permission);
- `DELETE /stores/{store}` (cannot remove the last store).

Product cost routes:

- `GET /products/costs/template` (download the protected XLSX for the active store; `missing=1` for missing costs);
- `POST /products/costs/import` (parse and preview), `/import/confirm`, `/import/cancel`;
- `PATCH /api/cabinet/products/cost` (inline save for the active store).

## Stack

- **Laravel 12** / PHP 8.2+; the local Sail image uses PHP 8.4.
- **Blade**, **Tailwind CSS v4** (no `tailwind.config.js`), **Alpine.js 3**, **Vite 7**, **ApexCharts**.
- **MySQL 8**, Redis and Mailpit via Laravel Sail/Docker.
- **Queue/scheduler:** database queue with Sail `queue` and `scheduler` services;
  `QUEUE_CONNECTION=database`. The scheduler runs `ozon:sync-dispatch` and `wb:sync-dispatch`
  every minute. Configured Ozon/WB types are catalog daily, prices/stocks hourly, orders every
  15 minutes, returns every 30 minutes, finance hourly, advertising hourly and reviews hourly
  (WB also has ratings). Each type is reconciled weekly by default; the operations page can queue
  a chosen type immediately.
- **Pest** feature tests use in-memory SQLite; the running application uses MySQL.
- No React, Vue, Livewire, Filament or Inertia. Do not add Composer/NPM dependencies without approval.

## Cabinet Architecture

### Account and stores

- One `User` (account/profile) owns many store workspaces. Store rows remain in the existing
  `sellers` table: `sellers.user_id` is no longer unique, and each seller has `store_name`,
  `marketplace`, `data_source`, connection state, `api_key`, `client_id`, and optional Performance
  credentials; Ozon stores also keep `subscription_type`, `api_key_expires_at`, `api_methods`,
  `roles_checked_at`, `reviews_synced_at`, `reviews_unavailable` and
  `reviews_unavailable_reason`. The `users` table owns `phone`, `inn`, profile `avatar_path` and `store_limit`. The
  old `sellers.avatar_path` column is legacy data only: store avatars are no longer editable or
  displayed.
- `User::stores()` is the canonical relationship. `User::seller()` is kept only for legacy
  compatibility and tests; do not use it to resolve the active workspace in new code.
- In All stores mode `StoreContext::aggregate()` creates a synthetic seller with negative `id`.
  When any underlying store has `data_source = ozon`, the aggregate seller also gets
  `data_source = ozon` so an empty/non-Ozon store cannot blank the Ozon workspace; use
  `Seller::dataStoreIds()` (never the negative id directly) for seller-scoped Ozon queries, and
  return one account row per underlying store. This keeps Products, Prices, Stocks, Finance,
  Reviews, Advertising, product cards, unit economics and alerts filtered by the shared
  marketplace/store filters. Wildberries stores use `data_source = wb`; Yandex stores still use
  `data_source = none` and contribute no real data until Yandex support is added.
- `StoreRequest` requires exactly one marketplace for every created/edited store. The store form
  no longer offers “All marketplaces”; registration does not create a store. Existing legacy rows with `marketplace = null` remain
  readable and show “Marketplace not set” until edited; `CabinetDataService::marketplaceKeys()`
  still treats such a legacy store as all channels. A placeholder store created by
  `User::ensureSeller()` uses the first configured marketplace.
  Once a store has a marketplace, the marketplace and store name are locked in the form and
  ignored by `StoreController@update`; for Ozon and WB stores the name is the API seller name
  from the respective connection service.
- API connection fields: `api_key` is cast `encrypted` and hidden from model serialization;
  `client_id` is plain. Each marketplace in `config/marketplaces.php` declares
  `connection.api_key` / `connection.client_id`; currently Ozon is the only marketplace that
  requires a Client ID (Wildberries and Yandex Market require only an API key). The store form
  renders the required fields with Alpine (`x-model` on marketplace, disabled hidden fields) and
  `StoreController` clears fields not required by the saved marketplace. The API key input is
  password-only and is never prefilled after saving; a blank field preserves the saved key.
  `StoreController@update` preserves applicable values when a PATCH omits them.
- Each store has an explicit `data_source`: `demo` for seeded Demo Seller stores, `ozon` for new
  Ozon stores, `wb` for Wildberries stores, `none` for other stores. Only `demo` stores get
  generated catalog/accounts/warehouses/advertising fixtures; real-source stores read synced
  tables and other stores show empty states.
- Ozon connection check is implemented in `App\Services\Ozon\OzonConnectionService` using
  `OzonClient` and `POST /stores/{store}/check`. It calls `/v1/roles` and `/v1/seller/info`,
  stores company/currency/subscription/key-expiry plus key-role methods and `roles_checked_at`
  (`Seller::apiMethodAvailable()`, `reviewReadAvailable()`, `reviewReplyAvailable()`), and sets
  `connection_status` to `connected`/`error`/`unchecked`. Changing Ozon credentials clears the
  role and review diagnostics. When Performance credentials are present it also requests a
  Performance token and `GET /api/client/campaign` through `OzonPerformanceClient`, storing
  `performance_connection_status`/`performance_connection_error`/`performance_checked_at`; a
  Performance failure does not invalidate the Seller connection. The Performance token is cached
  per store and cleared when Performance credentials or the data source change. The check is
  available for real Ozon/WB sources. Seller API base URL, timeout, retry and rate-limit
  defaults live in `config/ozon.php` and `config/wb.php`; local `.env` points Ozon to
  `http://mock-ozon:8090` and WB to the mock-wb domain aliases before seeding.
- Ozon catalog sync is implemented in `App\Services\Ozon\OzonCatalogSyncService`: product list
  pagination, info, attributes, descriptions, content rating and category tree are fetched,
  normalized and upserted into `products`. The sync is idempotent, marks products missing from a
  later snapshot as `is_present = false` instead of deleting them, and updates
  `sellers.last_synced_at`. It is queued: `POST /stores/{store}/sync-catalog` and
  `ozon:sync-catalog` create a `sync_runs` row through `OzonSyncDispatcher` and dispatch
  `RunOzonSync`; the database queue worker executes it through `OzonSyncRunner`. The scheduler
  runs `ozon:sync-dispatch` every minute and queues due types (catalog daily by default). A
  per-store cache lock and an active-run check prevent parallel syncs. Retryable failures
  (`0`/`408`/`429`/`5xx`) are released with exponential backoff or `Retry-After`; non-retryable
  failures fail the run. Method errors go to `sync_errors`; status, mode, cursor and record count
  go to `sync_runs`. No sync runs inside a user HTTP request. The catalog stores current
  price/stock from product info; dedicated price/stock endpoints and snapshots are implemented
  by `OzonPriceSyncService`/`OzonStockSyncService`.
- `products` is generic by `seller_id + marketplace + external_product_id` and stores the fields
  the cabinet catalog needs, including content metadata and nullable `cost` (Ozon does not supply
  cost, so the UI shows `—` rather than a fabricated number). Archived or non-present products
  are excluded from the Ozon catalog view.
- `OzonPriceSyncService` calls `/v5/product/info/prices` with cursor pagination, updates
  `products` current price fields (`price`, `old_price`, `min_price`, `net_price`, `currency`),
  `price_indexes`, `commissions`, `acquiring` and `price_synced_at`, and stores one
  `product_price_snapshots` row per product per day. `CabinetPriceService` uses snapshots for
  Ozon history and falls back to the current catalog price before the first snapshot.
- `OzonStockSyncService` calls `/v4/product/info/stocks` for product totals,
  `/v2/product/info/stocks-by-warehouse/fbs`, `/v1/product/info/stocks-by-warehouse/fbo` and
  `/v1/analytics/stocks` for FBO enrichment. It updates `products` stock fields, status,
  `in_transit` and `stock_synced_at`, and writes `product_stock_snapshots` per product + warehouse
  + scheme + day with `is_current`. `CabinetDataService::warehouses()` and
  `CabinetAnalyticsService::stockRows()` use current Ozon snapshots for the warehouse filter and
  multi-warehouse rows. Optional FBS/FBO/analytics failures are recorded and do not stop the
  remaining blocks; product totals remain authoritative.
- `product_price_snapshots` and `product_stock_snapshots` hold history. `is_current` marks the
  latest stock snapshot set per store. Price history starts at the first snapshot; stock
  `in_transit` is populated from FBO analytics only, while FBS rows keep 0.
- `OzonOrderSyncService` loads `/v4/posting/fbs/list` and `/v3/posting/fbo/list` with
  `financial_data`/`analytics_data`, cursor pagination and period splitting. Each Ozon posting is
  stored as one `orders` row: the posting number is `order_number`, the Ozon order number/id,
  scheme, raw status/substatus, delivery method, warehouse, financial/analytics/raw payloads and
  `synced_at` are stored separately; `order_items` carry SKU, offer id, seller/customer price,
  commission and payout. Statuses are normalized to myPolka (`processing`/`shipped`/`delivered`/
  `cancelled`), FBS customer names come from `customer.name`, FBO customer stays empty and the
  presenter renders `—`. Incremental runs also fetch `last_changed_status_date`; a previously
  returned order is not overwritten back to another status.
- `OzonReturnSyncService` loads `/v1/returns/list` (initial lookback or incremental return/status
  change windows) into `marketplace_returns`, links by posting number to `orders`, stores return
  type/reason/status/product/amount/commission/compensation/storage/place data and keeps the raw
  payload. A full return updates the linked order to `returned`; a partial return stays at item/
  return level. Missing postings are stored and recorded as sync errors, not dropped.
- `OzonFinanceSyncService` caches `/v1/finance/accrual/types` in `finance_accrual_types`, loads
  `/v1/finance/accrual/by-day` across the window, resolves posting groups through
  `/v1/finance/accrual/postings`, stores individual `finance_accruals` rows (type id/name,
  signed amount, date, accrual id, posting, SKU, quantity, seller price, category) and stores
  `/v1/finance/balance` snapshots in `finance_balances`. Missing posting accruals are recorded as
  sync errors. Finance types are mapped to `FinanceType`; unknown Ozon types fall back to
  `other`, and type 9 is `acquiring`.
- `marketplace_returns`, `finance_accruals`, `finance_balances` and `finance_accrual_types` are
  the persistence layer for Stage 4.2. `CabinetFinanceService::transactions()` uses accrual rows
  for Ozon stores (with real Ozon types) and order-derived fixtures for demo stores. The Finance
  details block shows `Top stores` when several stores exist and switches to `Top operations` when
  a single store/account exists, so the companion block does not become sparse.
- `OzonAdvertisingSyncService` loads Performance campaigns through `GET /api/client/campaign`
  (pagination), upserts `ad_campaigns` (external ID, title, mapped type/status, raw state,
  payment type, budgets converted from millionths of a ruble, start/end dates, placement and raw
  payload), then requests `POST /api/client/statistics` in chunks of at most 62 days with
  `groupBy: DATE`. It polls `GET /api/client/statistics/{UUID}` and downloads
  `GET /api/client/statistics/report`; `OzonPerformanceReportParser` handles both a single CSV
  and a ZIP of `<campaign_id>.csv` files (UTF-8 BOM, `;`, decimal comma, Russian or English
  headers). Daily rows go to `ad_campaign_stats` with impressions/clicks/spend/orders/revenue and
  derived CTR/CPC/DRR. Rows whose date cell is not a real date (for example the total label
  `Итого`) are skipped so empty reporting windows cannot fail the sync. Report windows and stored
  report dates are Moscow-based.
- Ozon advertising defaults: hourly sync, 365-day initial lookback, 62-day report windows and
  configurable report polling (`OZON_SYNC_ADVERTISING_*`, `OZON_PERFORMANCE_REPORT_*`). The
  scheduler skips `advertising` when a store has no Performance credentials; those stores render
  Advertising as empty (with a notice) and never receive demo advertising fixtures.
- `CabinetAdvertisingService` uses fixture campaigns for `demo` stores and
  `ad_campaigns`/`ad_campaign_stats` for Ozon stores. `AdType` maps Ozon
  `SKU`/`SEARCH_PROMO`/`BANNER`/`VIDEO_BANNER` (plus `other` fallback); `AdStatus` maps running/
  paused/stopped/archived/inactive states. The campaign detail modal shows daily budget, total
  budget, payment type, and real daily charts. The top campaigns/insights and table use actual
  spend/revenue/DRR/orders.
- `CabinetAnalyticsService` uses actual `ad_campaign_stats.spend` for Ozon stores (including
  ad-only days) in Dashboard totals, daily charts, DRR and net profit; it no longer applies the
  demo `ADS_RATE` to Ozon stores. `CabinetUnitEconomicsService` uses the same actual ad spend for
  the summary and allocates it across product rows by revenue share. Missing advertising data for
  an Ozon store means zero ad spend, not a fabricated estimate.
- `OzonReviewSyncService` loads `/v2/review/list` with `published_from`/`published_to` filters and
  `last_id` cursor pagination, upserts `marketplace_reviews`, maps product names from catalog SKUs
  and fetches `/v1/review/comment/list` per review when `comments_amount > 0`. Comments are stored
  in `marketplace_review_comments`; `answered`/`answer_text`/`answer_published_at` are derived from
  the latest published owner comment. Initial lookback is 365 days, incremental overlap 3 days by
  default; after a subscription-restricted run the next run does a full refresh. Reviews use a
  403 guard: `reviews_unavailable` is set on the store and the sync run still completes without a
  `SyncError`; successful runs clear it and set `reviews_synced_at`.
- `CabinetReviewService` uses fixtures for `demo` stores, but for Ozon stores reads
  `marketplace_reviews`/`marketplace_review_comments`. The author is `Ozon customer`, the product
  name comes from the catalog (SKU fallback), and the review table exposes Ozon status/media
  counts. Real replies call `/v1/review/comment/create` with `mark_review_as_processed`, then
  persist the owner comment and update the review to `answered`/`PROCESSED`; API failures return
  translated JSON errors. Ozon stores never read session demo replies; `reviews_unavailable` adds
  a yellow notice to the Reviews summary.
- `CabinetProductCardService` keeps the demo checklist for demo stores, but for real Ozon stores
  uses `title`, `brand`, `photo`, `description`, `characteristics`, `has_video`,
  `content_rating` and `barcode` checks (8 checks) and omits SEO/cost. Ozon cards expose
  `supports_seo=false`, `supports_content_rating=true`, raw content rating and media presence;
  missing `content_rating` renders as missing/`—`, not a random value. Demo cards keep their
  existing 9-check SEO/cost checklist.
- Ozon/WB sync type defaults: catalog daily, prices/stocks hourly, orders every 15 minutes,
  returns every 30 minutes, finance hourly, advertising hourly and reviews hourly; WB also has
  ratings. Initial/incremental windows and frequencies are configured under `ozon.sync.types.*`
  and `wb.sync.types.*` with the corresponding `*_MINUTES` / `*_LOOKBACK_DAYS` env variables;
  the scheduler dispatches due types per store per minute.
- `sync_runs` and `sync_errors` are generic sync state tables (`seller_id`, `marketplace`, type,
  mode, status, cursor, records, error, timestamps; errors by method/external id/code/message/
  category). `SyncErrorCategory` classifies errors into `credentials`, `permission`,
  `subscription`, `rate_limit`, `server`, `network`, `request` and `unknown`.
  Statuses are `queued`, `running`, `success`, `partial`, `failed`; modes are `manual`,
  `initial`, `incremental`, `reconciliation`. Reconciliation ignores incremental windows for
  orders, returns, finance, advertising and reviews. One active run per store is enforced by the
  dispatcher and the job lock.
- `App\Services\Ozon\OzonClient` and `OzonPerformanceClient` are the Seller and Performance HTTP
  clients (credentials, timeouts, rate limiting and error recording). `OzonPerformanceClient`
  also paginates campaigns, submits/checks statistics reports and downloads CSV/ZIP reports.
  `OzonConnectionService` checks Seller/Performance access; `OzonSyncDispatcher`, `OzonSyncRunner`
  and `OzonSyncScheduler` own queued/scheduled syncs; `App\Services\Sync\SyncRecorder` persists
  progress, errors and final status.
- `App\Services\Wb` mirrors the Ozon sync architecture for Wildberries: `WbClient`,
  `WbConnectionService`, catalog/price/stock/order/return/finance/advertising/reviews/ratings
  sync services, `WbSyncDispatcher`, `WbSyncRunner`, `WbSyncScheduler`, `RunWbSync`,
  `wb:sync-dispatch` and `wb:sync-catalog`. WB rows use the generic data tables with
  `marketplace = wildberries`.
- `App\Services\Stores\StoreContext` supports single-store mode and the “All stores” selection
  (`StoreContext::ALL_STORES`, session value `all`). `StoreContext::aggregate()` builds a
  non-persisted synthetic `Seller` (negative id, aggregate store IDs) for all-stores mode;
  `User::ensureSeller()` returns it when `isAll()` is true. `Seller::orderQuery()` handles both
  single and aggregate scopes; use it instead of `$seller->orders()` in request code.
  `StoreController@activateAll` switches to all stores (`POST /stores/activate-all`).
- All stores aggregates orders/analytics into one synthetic scope with `store_name = All stores`
  and `marketplace = null`, so all marketplace keys and filters are available. In single-store
  mode `User::activeStore()` is the selected store and request `marketplace()` methods force its
  marketplace; in all-stores mode `activeStore()` is null, so a marketplace query filter is
  honoured. Stage 5 read services resolve each underlying real store's marketplace, so a mixed
  Ozon + WB aggregate includes both; Ozon Performance and sync writes remain per-store. Requests that validate local filters with store accounts/warehouses
  (`StockIndexRequest`, `FinanceIndexRequest`) use `ensureSeller()` so they see the aggregate.
- `App\Services\Stores\StoreLimit` resolves the limit from `users.store_limit`, then
  the current subscription plan's `max_stores`, then `config('stores.default_limit')` for
  accounts without a subscription. Marketplace limits use the plan's `max_marketplaces`;
  manual `users.store_limit` does not replace a plan marketplace limit. `StoreController`
  checks both limits on every create path and the store form disables unavailable
  marketplaces.
- `StoreController` is the account-level CRUD module (`/stores`, `/stores/create`, edit/update/
  check/sync-catalog/operations/retry/reconcile/activate/activate-all/delete). Ownership is checked with
  `abort_unless($store->user_id === $request->user()->id, 404)`; there is no implicit global
  scope. Deleting the last store is forbidden and deleting a store cascades its orders/data.
- New accounts and stores start empty. Demo data is created only for the seeded Demo Seller
  workspace or by the `demo:append-orders` command; services now gate fixtures behind
  `Seller::usesDemoData()`. If a store's marketplace changes, orders from other channels remain
  in the database but are hidden by the store's marketplace scope.
- `App\Services\Media\AvatarStore` owns profile avatar upload and safe deletion. Its reference
  check still includes legacy seller avatar rows so shared files cannot be removed accidentally.
- `App\Services\Cabinet\ProductCostService` owns the cost template rows, XLSX preview parsing and
  cost upserts. Manual cost source is `product_costs`; `ProductCost` and the catalog overlay keep
  it separate from marketplace sync fields.
- The profile page manages account identity (`name`, `email`, `phone`, `inn`, profile avatar). Store name
  and marketplace live only in the stores module; store avatars are not part of the UI anymore.
  Email, phone and INN are set at registration and rendered read-only;
  `ProfileUpdateRequest` intentionally omits them and `ProfileController` never updates them.
  Do not reintroduce store avatar upload fields or editable email/phone/INN.

### Settings and subscription plans

- `settings` stores business settings as dot-key/value JSON rows. `SettingsService` seeds
  missing defaults from config, applies rows over runtime config and persists overrides;
  `SettingsServiceProvider` overlays them at boot. Seeded groups are `marketplaces`, `stores`,
  `ozon`, `cabinet` and `subscription`. Infrastructure secrets stay in `.env`/config.
- Keep defaults in the config files. The DB is authoritative after seeding; a missing DB row
  falls back to the config default. `marketplaces.*.enabled = false` removes a marketplace from
  the effective config (settings provider filters it after overlay).
- `subscription_plans` holds the hidden `trial` plan and public `start`, `standard` and `pro`
  plans with monthly price, store/marketplace/product limits and localized names. Seed data is
  in migration `2026_12_30_000035_seed_subscription_plans`.
- `subscriptions` holds one current subscription per user (`plan_id`, `period`, `source`,
  `starts_at`, `ends_at`). `SubscriptionService` provisions a 14-day trial on registration,
  backfills existing accounts with `standard` for one month, and implements activate/extend/
  switch/expiry plus status and days-remaining helpers. `StoreLimit` now enforces the plan's
  store and marketplace limits.
- `ProductAccessService` resolves the account-wide product limit: active plans use
  `max_products`, trial stays unlimited, and expired accounts use
  `subscription.expired_visible_products` (2). The visible set is the first N stable listing IDs;
  product data is never deleted. `CabinetDataService` filters catalog and orders (with per-order
  item allocation and totals), Finance filters Ozon accruals by SKU, Reviews filter by listing,
  and order queries/presenters/reports use the same scope. The app layout shows the expired or
  over-limit banner; table APIs add `allowed_count`, `locked_count` and `total_products` meta,
  and the table shell shows a blurred locked-products preview.

### Registration, sign-in and onboarding

- `RegisterRequest` requires `email`, `phone`, `inn` and a confirmed password; it has no `name`,
  `store_name` or `marketplace`. Email is lowercased, phone is normalized to digits by
  `App\Support\PhoneNumber`, INN spaces are stripped, and all three are unique by validation and
  unique indexes. Duplicate messages explain which identity field already exists.
- `RegisteredUserController` creates only the user (temporary name = email local part), logs the
  user in and redirects to `stores.create`. It never creates a store or demo orders.
- `LoginRequest` uses `identifier`: an email when it contains `@`, otherwise a normalized phone.
  The login rate-limit key and validation error use `identifier`.
- `EnsureStoreExists` protects workspace pages and APIs. Users without a store are redirected to
  `/stores/create` (or receive `409` JSON on API calls). `/stores`, `/profile` and logout
  remain available before the first store exists.

### Shared filter and period

- `App\Http\Requests\CabinetFilterRequest` validates the shared `marketplace` and `period`
  inputs and exposes `period()`, `marketplace()` and `filterMeta()`.
- `CabinetPeriod` owns the whitelist (`7d`, `14d`, `month`, `quarter`, `90d`, `year`). Rolling
  windows include today; calendar periods run from the start of the current calendar period.
- Page-specific index requests extend `CabinetFilterRequest`, validate local table filters and
  are the only place table query values are whitelisted.
- `GET /api/cabinet/counters` also uses `CabinetFilterRequest`, so the sidebar badges reflect the
  same marketplace/period context as the current page.
- The header store filter controls the marketplace filter. A selected store with a marketplace
  keeps the marketplace group visible but renders only that marketplace as the highlighted
  option (the All option is hidden) and request `marketplace()` methods force it. “All stores”
  (and legacy stores with `marketplace = null`) renders the All option plus every
  All/Ozon/WB/Yandex option. The filter config in `layouts/app.blade.php` carries the same
  allowed keys/default so the Alpine filter store does not retain a marketplace disallowed by a
  newly selected store.
- `CabinetDataService::marketplaceKeys($seller)` is the single source for store-scoped
  marketplaces (accounts, warehouses, catalog, channel breakdowns, product/stock donuts and price
  donut). Always pass `$seller`; do not call `marketplaceKeys()` without the seller argument in
  new code.
- `DemoDataService::seedForSeller()` uses the store marketplace for every generated order when
  one is set. It is used by the seeder and explicit demo commands, not by registration or
  store creation.

### Table API convention

Table controllers return:

- `data` — ready-to-display rows (formatted labels plus `*_raw` values where sorting needs them);
- `meta` — `CabinetTable::meta()` pagination metadata;
- `state` — canonical `sort`, `dir`, `page`, `per_page`, `search`, local `filters`, global
  `marketplace`/`period`, and a shareable `url`.

`App\Support\Cabinet\CabinetTable` owns `DEFAULT_PER_PAGE`, `PER_PAGE_OPTIONS`, pagination and
null-safe sorting. Pages past the end are clamped to the last page. Do not pass raw client sort
fields to a query builder; sortable fields are explicit closures in the API controller.

### Product costs

- Manual costs live in `product_costs` keyed by `seller_id + sku + effective_from`; do not store
  the only copy in `products.cost`: Ozon catalog sync writes `cost = null` and demo catalogs are
  generated. The catalog overlay reads the latest cost effective on or before today, then falls
  back to products.cost or demo fixture cost. `CabinetDataService::costAt()` resolves the version
  effective on an order date for historical COGS; if a SKU has history but no version yet at that
  date it returns null instead of applying a future cost retroactively.
- Cost is editable inline in Products for the selected store; the Alpine `productCosts` component
  PATCHes `/api/cabinet/products/cost` and refreshes the table. Costs are per store and SKU, so
  the same SKU can have a different cost in another store. Inactive cells show the formatted cost
  plus a pencil icon; editing opens a text field with accept/cancel buttons inside it. Enter or
  accept saves, Escape or cancel discards, and blur never saves.
- The XLSX template has eight columns: hidden store id, SKU, product, store, marketplace, current
  cost, new cost and effective date. The new-cost and effective-date columns are unlocked; the
  server verifies the store and SKU and ignores all other edited columns. Blank new cost skips the
  row; a blank date means today. Imports use a preview token stored under
  `storage/app/private/product-cost-imports`; confirm applies valid rows and cancel deletes the
  token. Do not add a spreadsheet Composer dependency.
- Cost import/export and inline editing require a concrete active store; in All stores mode the
  Products page disables them and shows a notice. The Prices page shows a non-editable cost column.
  `/products/costs/history` lists versions with effective date, previous/new cost, update time
  and the currently active version; inline edits create or replace today's version.
- A successful cost edit or import updates margin, product-card checks and current catalog data
  through `CabinetDataService::catalog()`. Analytics and unit economics use order-date costs for
  historical orders; reports and product cards intentionally keep current catalog costs.

### Services

- `CabinetDataService` — seller accounts, warehouses, marketplace metadata and listing catalog.
  For `demo` stores catalog/accounts/warehouses are deterministic fixtures; for real
  Ozon/WB stores the catalog reads present, non-archived rows from `products` and warehouses read
  current `product_stock_snapshots`; real accounts expose one account per store for Finance
  filters and store breakdowns. The other generated fixture services must not run for non-demo
  stores.
- `CabinetAnalyticsService` — comparisons, aggregates, listing sales, channel/account breakdowns,
  ABC, top products, product rows/insights, stock rows/insights. For real Ozon/WB stores
  `stockRows()` reads current `product_stock_snapshots` per warehouse and falls back to catalog
  rows before the first stock sync; ad spend comes from `ad_campaign_stats` instead of the demo
  rate.
- `CabinetFinanceService` — seller ledger. Demo stores derive it from orders; Ozon/WB stores map
  `finance_accruals` rows to Finance types and operations. The companion details block uses
  `Top stores` for multiple stores and `Top operations` for a single store/account.
- `CabinetUnitEconomicsService` — store summary (5 KPI cards, price structure, growth potential),
  per-listing rows and product detail (waterfall bars, donut structure and price/DRR scenarios).
  For Ozon stores it reads synced postings/order items; advertising is allocated from actual
  `ad_campaign_stats` spend by product revenue, while commission/logistics/storage/tax
  allocation still uses the existing rate-based layer. Finance uses actual `finance_accruals`;
  wiring actual accrual fees into unit economics is a follow-up.
- `CabinetProductCardService` — completeness checklist, content rating, quality distribution,
  table rows and per-card detail. Demo stores use the 9-check checklist with SEO/cost; real Ozon
  stores use the 8-check real-data checklist (title, brand, photo, description, characteristics,
  video presence, content rating, barcode). Quality fields live in `CabinetDataService::catalog()`.
- `CabinetReportService` — report counts, CSV/XLSX export rows for orders, products and finance,
  and last-export timestamps in the cache.
- `OrderSummaryService` — builds the four Orders KPI cards for the period/marketplace scope:
  all-status order count, billable revenue, average billable order and cancelled/returned count
  with its share of orders.
- `OverviewService` — builds the stage 1 overview payload.
- `CabinetAdvertisingService` — demo stores use 5 seller accounts × 3 campaign types (search,
  auto, banners) with deterministic daily metrics; real Ozon/WB stores read `ad_campaigns` and
  `ad_campaign_stats`, including top campaigns, status/type filters and modal daily series.
- `CabinetPriceService` — current catalog prices plus deterministic history sampling for demo
  stores; real Ozon/WB stores use `product_price_snapshots` and fall back to the current catalog
  price before the first snapshot.
- `CabinetReviewService` — two reviews per listing for demo stores with deterministic ratings,
  localized text, authors, answers and session replies. Ozon/WB stores read synced
  `marketplace_reviews`/comments, reply through the marketplace API, and use
  `reviews_unavailable` for the restricted state; demo session replies are never used for real
  stores.
- `CabinetAlertService` — demo alerts use generated timestamps/seed resolutions; Ozon/WB alerts
  are derived from real stock, advertising, review and price rows plus the latest failed/partial
  sync run per type. Real resolutions live in `alert_resolutions`; their alert timestamps use
  actual sync-run times.
- `CabinetDemoState` — session-scoped demo review replies and resolved demo alerts, keyed by
  seller ID. This is intentionally not in MySQL.
- `CabinetCounterService` — unanswered reviews and open alerts for the current filter.
- `OzonClient`, `OzonPerformanceClient`, `OzonConnectionService`, `OzonCatalogSyncService`,
  `OzonPriceSyncService`, `OzonStockSyncService`, `OzonOrderSyncService`,
  `OzonReturnSyncService`, `OzonFinanceSyncService`, `OzonAdvertisingSyncService`,
  `OzonPerformanceReportParser`, `OzonReviewSyncService`, `OzonOperationsService`,
  `OzonSyncDispatcher`, `OzonSyncRunner`, `OzonSyncScheduler`, `OzonRequestLimiter`,
  `SyncRecorder` and `SyncErrorCategory` — Seller/Performance transport, connection checks,
  queued/scheduled catalog/price/stock/order/return/finance/advertising/reviews sync, operations
  metrics/diagnostics, CSV/ZIP report parsing, classified errors, retries/rate limits and sync
  state persistence.
- `WbClient`, `WbConnectionService`, `WbCatalogSyncService`, `WbPriceSyncService`,
  `WbStockSyncService`, `WbOrderSyncService`, `WbReturnSyncService`, `WbFinanceSyncService`,
  `WbAdvertisingSyncService`, `WbReviewSyncService`, `WbRatingSyncService`,
  `WbSyncDispatcher`, `WbSyncRunner`, `WbSyncScheduler` — the WB equivalent, plus ratings and
  JWT category decoding. WB operations reuse `SyncRecorder`/`SyncErrorCategory` and the generic
  operations service.
- `StoreContext` — active-store resolution, all-stores mode and the synthetic aggregate store
  scope (including the `current()`/`isAll()`/`activateAll()` API).
- `StoreLimit` — per-account store creation limit for the future subscription layer.
- `SettingsService` — DB-backed business settings, config overlay and default seeding.
- `SubscriptionService` — trial provisioning, existing-account backfill, plan activation,
  extension and switch, effective status and days remaining.
- `ProductAccessService` — account product universe, plan/expired product visibility,
  order-query scoping and locked/total table metadata.
- `DemoDataService` — deterministic demo-account workspace generator; for a store with a
  marketplace it only generates orders in that marketplace. `appendOrdersForSeller()` adds
  additional orders to an existing store, continuing `MP-{sellerId}-{sequence}` numbers through
  now.
- `AvatarStore` — profile avatar storage and reference-safe cleanup (legacy store references are
  still checked to avoid deleting a shared file).

Do not add permanent database tables for these demo mutations. New cabinet sections should
follow the same deterministic-fixture approach unless the user asks for persistence.

### Stage 2 behaviour

- Advertising filters: search, status (`active`, `paused`, `inactive`, `stopped`, `archived`),
  type (`search`, `auto`, `banner`, `sku`, `search_promo`, `video_banner`, `other`), sorting and
  pagination. Campaign detail returns aggregate metrics plus SVG path data, daily arrays, budget,
  payment type and raw Ozon type/status for real campaigns.
- Prices filters: search and sorting only; the shared period changes change/min/max/history.
  Current-price summary and channel donut reflect the current snapshot.
- Reviews filters: search, rating, answer status (`answered`, `unanswered`), sorting, pagination.
  Demo replies are session-scoped; Ozon replies call `/v1/review/comment/create` and persist the
  owner comment plus the answered/PROCESSED local state.
- Alerts filters: search, severity (`info`, `warning`, `critical`), type (`stock_low`, `ad_drr`,
  `review_unanswered`, `price_drop`, `sync_error`), status (`open`, `resolved`), sorting,
  pagination. Demo resolutions use the seller session; Ozon resolutions use `alert_resolutions`
  and Ozon `sync_error` alerts come from actual failed/partial sync runs.
- Review replies shift the current answer to `answered` and can change the unanswered alert count.
  Alert resolutions update status, summary and sidebar counters.
- Status, type and severity labels come from enums in `App\Support\Cabinet`.

### Stage 3 behaviour

- Unit economics is built on the same billable-order totals as analytics (`revenue`, `cogs`,
  `commission`, `logistics`, `storage`, `ads`, `tax`, `net_profit`). Per-listing rows allocate
  order logistics by line revenue; product detail returns both period and per-unit waterfall
  series, 7-row price structure, break-even units and `Base`/`DRR 5%`/`Price +5%`/`Price -7%`
  scenarios.
- Product cards use deterministic content metadata from `CabinetDataService::catalog()`
  (`brand`, `photo_count`, `description_length`, `characteristics_count`, `video_count`,
  SEO flags, barcode and `marketplace_score`). Completeness is 65% checklist + 35% marketplace
  score. Quality status thresholds are `>=80` good, `>=55` average, otherwise bad.
  For Ozon stores the checklist instead uses real catalog data, `has_video`, `content_rating` and
  barcode (8 checks, no SEO/cost); the modal hides SEO, shows the Ozon content rating and treats a
  missing rating as missing/`—`.
- Reports are download cards for `orders`, `products` and `finance` with CSV (`;`, BOM) and
  XLSX (`App\Support\Export\XlsxWriter`, no external package) exports. Products export the
  current catalog regardless of period; orders and finance use the selected period and marketplace.
- The new sections and the Ozon Sync link are grouped under the sidebar “Tools”
  (`mypolka.sidebar.tools`), separate from the workspace navigation. On the dashboard the
  change feed sits beside the revenue chart; attention spans two columns beside ABC.

### Async cabinet UI

- `resources/views/components/cabinet/table-shell.blade.php` — shared table shell: search,
  local filter slot, skeleton, error/retry, pagination and page-size select. It renders the
  config with `Js::from(...)` into `x-data="cabinetTable(...)"`.
- `resources/js/components/cabinet-table.js` — generic Alpine table state, `AbortController`,
  URL sync, local filters, `popstate`, and `cabinet-filter-changed` handling.
- `resources/views/components/cabinet/insights.blade.php` + `cabinet-insights.js` — generic
  full-width KPI row (4 cards; 6 for Products) with a second row pairing the channel/quality
  donut and a companion details/ranking card (used by products, stocks, finance, prices and
  product cards).
- `resources/views/components/cabinet/summary-cards.blade.php` — generic cards used by the
  page-specific advertising, reviews, alerts and orders summaries.
- `resources/views/components/cabinet/orders-summary.blade.php` — Orders KPI cards backed by
  `/api/orders/insights`.
- `cabinetSummary` (`resources/js/components/cabinet-summary.js`) — async cards/custom summary
  data; used by `advertising-summary`, `reviews-summary`, `alerts-summary`,
  `orders-summary`, `unit-economics-summary` and `reports-summary`.
- KPI/summary cards use `x-cabinet.kpi-card`, `x-cabinet.kpi-icon` and
  `x-cabinet.kpi-skeleton` in the dashboard style: compact `p-4` cards, `size-9` icon tiles,
  label/value/hint hierarchy. Card payloads include an `icon` name; the icon registry lives in
  `resources/views/components/cabinet/kpi-icon.blade.php` and new SVG icons live in
  `resources/views/components/svg`. `summary-cards`, `insights` and
  `unit-economics-summary` all use the shared card; keep new KPI cards narrow and icon-enabled.
  Insights payloads return `cards`, `donut` and `details` (title, subtitle, optional total,
  items with label/value/percent/color, empty). The companion details block renders a
  progress-bar ranking: top products (Products), stock by warehouse (Stocks), price ranges
  (Prices), top stores or top operations (Finance) and top issues (Product cards). Keep the KPI
  row separate and pair the donut (5/12) with the details block (7/12) in the second row so it
  stays balanced.
- `x-cabinet.sort-th` — sortable table header.
- Detail modals use `x-ui.dialog` and server-rendered SVG paths from `App\Support\Cabinet\Sparkline`:
  - `advertising-detail-dialog`
  - `price-history-dialog`
  - `stock-history-dialog`
  - `review-reply-dialog`
  - `alert-resolve-dialog`
  - `unit-economics-detail-dialog`
  - `product-card-detail-dialog`

Important Alpine details:

- `x-ui.dialog` is `uiDialog()` and owns an `open` boolean. Parent wrapper components must not
  define a method named `open` (it would shadow the dialog state). Use `load()` for detail
  fetches and `prepare()` for mutations. The event handlers then call `load(...); show()` or
  `prepare(...); show()`.
- Modals are teleported by `x-ui.dialog`. Data expressions inside a hidden modal still evaluate;
  wrap null-sensitive content in `<template x-if="campaign">` / `<template x-if="history">`.
- `x-ui.dialog.close` can be used as a child of `x-ui.button`; `x-ui.button` also supports
  `as="a"` for link-style actions.
- A successful review reply/resolve updates `Alpine.store('cabinetCounters')` and dispatches
  `cabinet-data-changed`; summaries/tables refetch, sidebar badges update.
- `cabinet-filter-changed` is dispatched by `Alpine.store('cabinetFilter')`; every async summary,
  table and the counters store react to it without a page reload.
- Live sidebar badge markup uses `Alpine.store('cabinetCounters')` with small skeleton pills while
  the counters request is loading.
- The header store filter (`components/header/store-switcher.blade.php`) renders an “All stores”
  option plus each store; all-store selection posts to `stores.activate-all`, individual stores
  post to `stores.activate`, and both keep the current path via a hidden `redirect`. Store
  options use initials/the store icon instead of store avatars. The account menu uses the account
  avatar and exposes Edit profile, Store settings, Language and Sign out; there is no Support or
  duplicate “Account settings” item. The “All stores” row uses center alignment so its label is
  vertically centered with the store icon.
- The sidebar collapse button switches between `x-svg.chevrons-left` while expanded and
  `x-svg.chevrons-right` while collapsed. Keep the same state-driven icon on the mobile sidebar
  toggle.

### Overview and orders

- `/dashboard` is the async overview (stage 1), not the old recent-orders page. Its attention
  widget currently derives stock signals from `CabinetAnalyticsService::stockRows`.
- `/orders` is the separate full orders page: four KPI cards from `/api/orders/insights` above
  the async table backed by `/api/orders`; it does not render on the overview. Keep
  `OrderSummaryService`, `OrderIndexRequest`, `Api\OrderController`, `orders-summary.blade.php`,
  `orders-table.js` and `components/main/dashboard/seller/orders-table.blade.php` in sync when
  changing orders.
- Orders sort/filter whitelists live in `OrderIndexRequest` and `Api\OrderController`; page-size
  constants live on `Order`. Do not duplicate whitelists in JS or Blade.
- Orders search covers posting/order number (including the Ozon external order number), customer
  name, product name and SKU. The orders table
  keeps its status filter and active-filter chips, but its search input is in the toolbar and its
  page-size selector is in the table footer, matching the generic cabinet tables.

## Conventions

- **New page**
  1. Add a route in `routes/web.php`.
  2. Add title/description keys in `config/page-meta.php`.
  3. Create the view in `resources/views/pages/...` (seller pages extend `layouts.app`).
  4. Add both locale strings.
  5. Add the sidebar item in `MenuHelper::getMainNavItems()` or `getMenuGroups()` if applicable.
- **New reusable component**
  - Cabinet feature component: `resources/views/components/cabinet/<name>.blade.php`.
  - Generic primitive: `resources/views/components/ui/<name>.blade.php`.
  - Shared wrapper: `resources/views/components/common/<name>.blade.php`.
  - Always declare props with `@props([...])`.
- **New icons**: add `resources/views/components/svg/<name>.blade.php` and use `<x-svg.<name> />`.
  Sidebar icons are inline strings selected by `MenuHelper::getIconSvg()`.
- **Page structure**: seller pages start with `<x-common.page-breadcrumb ... />` (breadcrumb
  navigation only; it must not render a second page title), then exactly one `<h1>` page
  heading/subtitle, then the summary and table components. Keep the existing TailAdmin card/table
  visual language and dark variants.
- **State management**: use component-local Alpine `x-data`. Global theme is `Alpine.store('theme')`;
  shared cabinet filter is `Alpine.store('cabinetFilter')`; sidebar counters are
  `Alpine.store('cabinetCounters')` in the layout. Do not reintroduce the old TailAdmin direction store.
- **Dialogs**: use `x-ui.dialog`; open via window events from table actions. Do not hand-roll new
  modal positioning or focus traps.
- **Charts**: server-side sparklines in detail modals use `Sparkline::paths()` and plain SVG.
  Overview ApexCharts live under `resources/js/components/chart/`; read config from Blade JSON and
  keep locale/formatters outside the chart module.
- The overview previous-period overlay is a dashed line rendered from a mixed area/line chart.
  ApexCharts applies chart-level `fill.type` to line strokes, so keep the `fill.type` array
  (`['gradient', 'solid']` with previous data) and the theme-aware slate previous-line color; using
  a single gradient fill makes the dashed line nearly invisible.

## Localization

- Supported locales: `en` and `ru`, configured by `config('app.available_locales')`.
- Product copy lives in `lang/en/mypolka.php` and `lang/ru/mypolka.php`. Framework messages live
  in `lang/{en,ru}/{auth,passwords,validation,pagination}.php`. `lang/en.json` is TailAdmin legacy.
- Every new user-facing string must be added to both locale files; never hardcode UI copy.
- `App\Http\Middleware\SetLocale` resolves locale from session, then cookie, then app default,
  and syncs PHP, Carbon and CarbonImmutable, and NumberFormatter.
- `GET /locale/{locale}` validates against configured locales, stores the choice in session,
  queues a one-year cookie and redirects back.
- Language switchers: `components/locale-switcher.blade.php` and the profile menu.
- Use `App\Support\Format` for localized numbers, currencies, percentages and dates.
- `layouts/head-meta.blade.php` resolves page meta keys; `<html lang>` comes from the active locale.
- Use `__('mypolka....')` in Blade/PHP. Validation attribute labels belong in the request's
  `attributes()` and use `mypolka.fields.*`.
- Alert and review fixtures use localized sample arrays in `mypolka.cabinet.reviews.samples.*`
  and `mypolka.cabinet.reviews.answers`.
- The app renders `dir="ltr"` for both supported locales. Keep RTL-safe logical CSS properties
  in reusable TailAdmin components.

## Styling and Theming

- Tailwind CSS v4 is configured only in `resources/css/app.css`; never create `tailwind.config.js`.
- Use theme tokens (`brand`, `gray`, `success`, `error`, `warning`, typography, shadows) and
  include `dark:` variants on every styled element.
- Marketplace brand colors are single-sourced:
  - labels/colors/dot classes: `config/marketplaces.php`;
  - CSS variables: `--color-marketplace-*` in `resources/css/app.css`;
  - dots use `dot_class` (`bg-marketplace-*`) from config/API.
- Landing preview and chart series must stay in sync with `config/marketplaces.php`.
- Do not hardcode marketplace colors in Blade/JS. TailAdmin brand blue may be used for
  non-marketplace charts (`#465FFF`), matching the theme's brand token.
- Brand logo/favicon assets live in `public/assets/images/{logo,favicon}/` and are loaded via
  `asset()`. Logo components are in `resources/views/components/brand/`. The identity is the
  wordmark `my.polka` (lowercase; the accent dot separates `my` and `polka`) and the p-dot tile.
  `mypolka-logo.svg`/`mypolka-logo-dark.svg` are the wordmark, while `mypolka-mark.svg` and the
  favicons use the p with a dot; update `favicon.svg`/`apple-touch-icon.svg` and regenerate the
  PNG/ICO from those sources. Both layouts include `layouts/favicons.blade.php`, which appends a
  `filemtime` version query to bust browser favicon caches.
- Keep page layouts' `<html lang>`/`dir`, favicon links and theme store intact.
- The interface accent is stored in `localStorage` under `mypolka-accent`, applied as
  `data-accent` on `<html>` by `layouts/accent-init.blade.php`, and mapped to the Tailwind
  `--color-brand-*` scale in `resources/css/accent.css`. Keep the landing, auth and cabinet
  pickers in sync through `x-ui.accent-picker` and `resources/js/accent.js`.

## RTL and Layout

- Use logical properties (`ms-*`, `me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`, `text-start`,
  `text-end`) and flip directional icons with `rtl:rotate-180` / `rtl:-scale-x-100`.
- Preserve the TailAdmin off-canvas drawer translation classes
  (`max-xl:-translate-x-full max-xl:rtl:translate-x-full`).
- The old TailAdmin language implementation (direction-only store/localStorage) is intentionally
  removed. The locale switcher changes real UI language; it does not alter direction.

## Testing and QA

- Start Sail before PHP commands if containers are stopped:
  `./vendor/bin/sail up -d`.
- Tests use SQLite in memory and RefreshDatabase:
  `./vendor/bin/sail artisan test`.
- Feature tests cover:
  - stage 1 APIs: `CabinetOverviewApiTest`, `CabinetProductsApiTest`, `CabinetStocksApiTest`,
    `CabinetFinanceApiTest`, `CabinetPeriodTest`;
  - stage 2 APIs: `CabinetAdvertisingApiTest`, `CabinetPricesApiTest`, `CabinetReviewsApiTest`,
    `CabinetAlertsApiTest`;
  - stage 3 APIs/exports: `CabinetUnitEconomicsApiTest`, `CabinetProductCardsApiTest`,
    `CabinetReportsTest`;
  - account/stores: `StoreManagementTest`, `ProfileTest`;
  - product costs: `ProductCostTest`;
  - pages/localization: `CabinetPagesTest`, `LocalizationTest`, `DashboardTest`;
  - demo data generation: `DemoDataOrderAppendTest`;
  - orders (table + KPI cards)/auth/brand/landing.
- Store coverage includes one-marketplace validation, encrypted API connection fields, the
  no-store-avatar form, All-stores aggregation/orders/overview, header marketplace option
  filtering, marketplace-specific API/Client ID fields, ownership and the last-store guard.
  `OzonConnectionTest` covers Seller/Performance connection success/error, missing credentials,
  credential secrecy, Performance token/campaign checks, Performance failure isolation and source
  selection; `OzonCatalogSyncTest` covers catalog mapping, pagination, idempotency,
  missing-product marking, queued route/command, job success/failure, retry/backoff/Retry-After,
  duplicate-run protection, scheduler due logic, rate limiting, sync status UI, real product API
  rows and no demo fallback; `OzonPriceStockSyncTest` covers price/stock sync, snapshots,
  Ozon Prices/Stocks APIs, price history and scheduler types; `OzonOrderFinanceSyncTest` covers
  FBS/FBO posting mapping and order APIs, returns linking/full returns, accrual/balance sync,
  Ozon Finance ledger rows and scheduler types; `OzonAdvertisingSyncTest` covers Performance
  campaign mapping, CSV/ZIP report parsing,
  62-day report chunking, actual ad spend in Advertising/Dashboard/Unit Economics, idempotency,
  a scheduler guard for missing Performance credentials and localized Advertising labels;
  `OzonReviewSyncTest` covers review/comment pagination, product-name mapping, answered state,
  Ozon reply persistence, subscription 403 handling, scheduler dispatch and error responses;
  `OzonProductCardsTest` covers the Ozon real-data checklist, content rating/media presence,
  missing-check filters and the `supports_seo`/content-rating detail flags;
  `OzonStockHistoryTest` covers the stock-history endpoint, snapshot date bounds and demo
  history; `OzonAlertsTest` covers real Ozon alert sources/timestamps, sync-error alerts and
  persisted alert resolutions; `OzonOperationsTest` covers error categories, role-method
  diagnostics, review 403 classification, reconciliation scheduling/lookback, the operations
  page, the all-stores operations overview, retry/reconcile actions and credential-reset
  diagnostics;
  `SettingsFoundationTest` covers seeded business settings, subscription plans, runtime config
  override, non-destructive default seeding and marketplace disabling;
  `SubscriptionLifecycleTest` covers registration trials, existing-account backfill, activation,
  extension, switching, expiry and days remaining;
  `SubscriptionLimitsTest` covers plan store/marketplace limits, trial rejection and the
  marketplace-limit error;
  `ProductLimitTest` covers plan product caps, stable-ID expiry teasers, API product redaction,
  order/dashboard scoping, banners and locked-count metadata;
  `SubscriptionUiTest` covers public pricing on the landing, the profile subscription card and
  plan activation/extension without payment;
  `AdminFoundationTest` covers the separate admin guard, Russian login default, active/inactive
  login, role permissions, audited login/logout and the admin:create command;
  `AdminUsersStoresTest` covers admin users search/filters, user card, blocking, store limits,
  admin store cards, credential visibility and Ozon sync/reconcile actions;
  `AdminPlansSubscriptionsTest` covers plan CRUD and deletion guards, subscription filters,
  manual activation/extension/end-date/revocation, required reasons and audit entries;
  `AdminSettingsTest` covers settings groups/search, typed config updates, marketplace
  disabling, validation, config-default reset and audit entries;
  `AdminSyncSystemTest` covers the global sync monitor, run filtering, retry visibility and
  system health data; `ThemeInitTest` verifies that every layout applies the saved theme in
  the document head;
  `AdminAdminsAuditImpersonationTest` covers administrator CRUD/self protection, audit
  filters/detail, seller impersonation/stop and blocked-user impersonation;
  `AuthTest` covers email/phone/INN registration uniqueness, phone/email login and no-store
  onboarding; `CabinetPagesTest` covers the Store settings
  menu link, removed Support/Account settings items, exactly one main `<h1>` per seller page;
  `ProfileTest` covers read-only email/phone/INN, name updates, and `DemoDataOrderAppendTest` covers
  appending orders.
  `AllStoresOzonTest` covers two real Ozon-source stores in All stores mode: every cabinet table,
  marketplace filters and per-store Finance filtering must stay populated.
  `OrderApiTest`/`OrdersPageTest` cover the order table filters, sorting and pagination plus the
  four Orders KPI cards and their period/marketplace scope.
  Stage 3 tests cover unit-economics summary/rows/detail, card quality filters and modal data,
  report insights, last-export cache, CSV BOM/headers and a readable XLSX worksheet.
- `tests/Pest.php` has `createCabinetOrder()` and `seedMarketingCabinet()` helpers. Use
  `$this->travelTo(...)` for deterministic period/review/price tests.
- Do not hardcode demo data into tests; build sellers/orders through the factories and helpers.
- Ozon integration mock: the workspace-root `mock-ozon/` service runs in the `sail` network as
  `http://mock-ozon:8090` and has persistent SQLite stores selected by credentials. Run its tests
  with `python3 -m unittest discover -s mock-ozon/tests -v`; do not use real Ozon credentials in
  automated tests. The new `mock-wb/` Stage 4 service runs as `http://mock-wb:8090` with WB domain
  host aliases, JWT tokens, two profiles and seeded catalog/orders/finance/returns/ads/reviews; run its tests with
  `python3 -m unittest discover -s mock-wb/tests -v`. The Stage 5 app integration uses
  `config/wb.php`, `app/Services/Wb`, `RunWbSync`, `wb:sync-dispatch`/`wb:sync-catalog`, and
  `docs/wb-integration-spec.md`. Mixed Ozon/WB all-stores aggregation, marketplace filters,
  report exports and admin WB store cards/actions are covered by feature tests.
- Browser QA scripts live in the workspace-root `.preview/qa-stage2/` (outside the app) and use
  the local Playwright install from the reference project. They cover:
  - all four new pages,
  - page-specific summaries,
  - modals and SVG charts,
  - review reply and alert resolve (including sidebar counters),
  - global filter and local filters,
  - skeleton/error states, dark mode and mobile layout,
  - absence of console/page errors.
  Login for QA is `demo@mypolka.test` / `password`.
- The latest polish QA is in the workspace-root `.preview/qa-fixes/fixes.cjs`. It verifies the
  previous-period chart stroke, `>>` / `<<` sidebar icons, orders search/page-size placement,
  profile INN/avatar with no store fields and the Stores module/switcher.
- Store-filter QA is in the workspace-root `.preview/qa-store-filters/qa.cjs`. It verifies the
  account menu/Store settings link, “All stores” alignment, no store avatars,
  all-stores/marketplace filter behaviour, dynamic API key/Client ID visibility per marketplace,
  single page headings, read-only profile email, profile avatar retention and the new signup
  fields (email, phone, INN; no name/store/marketplace).
- Stage 3 QA is in the workspace-root `.preview/qa-stage3/qa.cjs`. It verifies the Tools
  navigation, unit-economics summary and product modal (including the period/per-unit waterfall),
  product-card quality filters and review modal, report cards and a real CSV download.
- Onboarding/corrections QA is in the workspace-root `.preview/qa-corrections/qa.cjs`. It verifies
  phone login, removed dashboard demo badge/button, left-aligned breadcrumbs, compact attention
  heading, profile phone and the new registration fields.
- KPI design QA is in the workspace-root `.preview/qa-kpi/screenshot.mjs`. It uses Chromium
  headless to capture orders, products, prices, stocks, finance and product-cards screenshots for
  the demo account.
- Stage 4.2 QA is in the workspace-root `.preview/qa-kpi/stage42.mjs`. It activates a temporary
  Ozon store and captures real Orders/Finance screenshots.
- Stage 4.3 QA is in the workspace-root `.preview/qa-kpi/stage43.mjs`. It activates a temporary
  Ozon store and captures real Advertising, campaign-modal and Unit Economics screenshots.
- Stage 4.4 QA is in the workspace-root `.preview/qa-kpi/stage44.mjs`. It activates a temporary
  Ozon store and captures real Reviews, reply-modal, Product Cards and product-card modal
  screenshots.
- Stage 4.5 QA is in the workspace-root `.preview/qa-kpi/stage45.mjs`. It captures the stock
  history modal, real Ozon alerts and the store sync operations page.
- After changing JS/Blade assets run `npm run build` (or ensure the Vite watcher is running) and
  re-check the GUI at `http://localhost`.
- Keep `resources/views/layouts/app.blade.php`'s inline `Alpine.store('cabinetFilter')` block and
  the `cabinetCounters` store/scaffolding intact; they are required by all async cabinet pages.

## Don'ts

- Don't add Composer/NPM dependencies without asking.
- Don't add Filament, Livewire, Inertia or React/Vue to this app.
- Don't hardcode user-facing strings, error messages, aria labels or empty states in Blade/JS;
  add translation keys to both `lang/en/mypolka.php` and `lang/ru/mypolka.php` (or matching
  framework language file).
- Don't add UI strings only to `lang/en.json`; that file is legacy template content.
- Don't reintroduce the old full orders table or recent-orders dashboard layout on `/dashboard`.
- Don't alter sort/filter/page-size whitelists in only one layer; backend request, controller,
  frontend config/JS and tests must agree.
- Don't run `migrate:fresh`/`db:seed` against the live MySQL database: it already contains seller
  data. Use migrations or targeted updates.
- Don't commit `.env`, private keys, `vendor/`, `node_modules/`, `public/build/` or uploaded
  storage files. They are ignored intentionally.
- Don't create a `tailwind.config.js`, and don't inline CSS when Tailwind tokens/utilities exist.
- Don't edit vendor code or the upstream TailAdmin template directly for app features.
- Don't put private demo-mutation state in MySQL. Demo review replies and resolved alerts belong
  to `CabinetDemoState` and the current seller session; Ozon replies and Ozon alert resolutions
  belong to their database tables.
- Don't assume one store per user or use `$user->seller` for the active workspace. Use
  `ensureSeller()`, `activeStore()` or `StoreContext`; use `$user->stores()` for the collection.
- Don't manage store name/marketplace from the profile page. Those settings belong to the Stores
  module. Profile manages the account name and avatar and displays read-only email/phone/INN.
- Don't add store avatar upload fields or show store avatars again. The profile avatar is the
  only editable/displayed account image; `sellers.avatar_path` is legacy data.
- Don't offer an “All marketplaces” store option or create a store without one marketplace.
  Registration must not create a store. Legacy null-marketplace rows may be read, but new/edited
  stores must have one.
- Don't seed demo data from registration or store creation; use the seeder/demo commands
  explicitly for the Demo Seller workspace.
- Don't use `activeStore()` to resolve a seller for all-stores requests; it is null in that mode.
  Use `ensureSeller()` and `Seller::orderQuery()` for aggregate-safe data access.
- Don't reintroduce the duplicate “Account settings” item in the account menu; “Edit profile”
  already reaches the same profile page. The menu item for stores is “Store settings” (no
  Support item).
- Don't make profile email, phone or INN editable or accept them in `ProfileUpdateRequest`; they
  are fixed at registration.
- Don't render saved API keys or Performance secrets back into the store form. Use password
  inputs, blank values on edit and blank-preserves-current update semantics.
- Don't show demo fixtures for stores with `data_source` other than `demo`; add real DB-backed
  sources for Ozon stores instead of expanding fixture fallbacks. Don't fill missing Ozon cost or
  margin with fabricated numbers; keep them nullable and render the empty marker.
- Don't build Ozon price history from demo fixtures or a single synthetic point when
  `product_price_snapshots` exist; use the snapshot tables and the current catalog fallback.
- Don't build Ozon stock rows from catalog aggregates when `product_stock_snapshots` exist; use
  current per-warehouse snapshots and keep the warehouse filter in sync.
- Don't render KPI/summary cards without the shared `x-cabinet.kpi-card`/icon metadata; keep the
  dashboard-style compact cards.
- Don't place the insights donut beside the KPI cards; keep the KPI row full-width and pair the
  donut with the companion details block in the second row.
- Don't derive the Ozon Finance ledger from orders or demo fixtures when `finance_accruals` exist;
  use the accrual rows.
- Don't drop a return because its posting is missing; store it and record a sync error.
- Don't treat a delivered posting as final when a full return exists; the return sync marks the
  linked order as returned.
- Don't map Ozon finance type 9/10 to sale/commission; use `acquiring`/`other`.
- Don't fall back to demo advertising for an Ozon store when Performance credentials or campaign
  data are missing; render the empty/notice state instead.
- Don't apply the demo `ADS_RATE` to Ozon stores when real `ad_campaign_stats` exist (or when the
  store is an Ozon store without any ad data); use actual spend, with zero when no ad data is
  available.
- Don't request a Performance statistics report longer than 62 days; split into chunks and merge.
- Don't assume a multi-campaign Performance report is a CSV; Ozon returns a ZIP of per-campaign
  CSVs. Parse both and convert budgets from millionths of a ruble.
- Don't use demo/session reviews or replies for an Ozon store; read `marketplace_reviews` and
  `marketplace_review_comments`, send replies to Ozon, and persist the server state.
- Don't treat a missing reviews subscription (403) as a `SyncError` or fail the store sync; mark
  `reviews_unavailable` and show the notice.
- Don't use SEO/cost checks or `video_count` for Ozon product cards; use `has_video`,
  `content_rating` and the 8-check Ozon checklist. Never fabricate a missing content rating.
- Don't fabricate real marketplace sync-error alerts from account seeds; use the latest failed/partial run
  per type and real error categories.
- Don't store Ozon alert resolutions only in the session; single-store Ozon alerts use
  `alert_resolutions` (demo/aggregate scopes may use `CabinetDemoState`).
- Don't ignore the sync run mode: reconciliation must bypass incremental lookbacks and manual
  retry must reuse the failed run's type/mode.
- Don't run an Ozon/WB sync synchronously inside a user HTTP request; create a `sync_runs` row and
  dispatch `RunOzonSync`. Don't allow more than one active sync run for a store.
- Don't conflate Seller and Performance connection state; keep `connection_status` and
  `performance_connection_status` separate, and don't fail the Seller check because Performance
  failed.
- Don't render a second page title through `page-breadcrumb` or add another `<h1>` on a seller
  page. Keep one main heading per page.
- Don't show Client ID for Wildberries/Yandex Market or show connection fields a marketplace
  does not require; extend `config/marketplaces.php` connection flags instead.
- Don't expose report exports without authentication and `ensureSeller()` tenant scope; keep
  report row builders in `CabinetReportService` instead of querying in Blade or controllers.
- Don't hardcode product-card checklist fields in Blade/JS; add them to `CardCheck` and both
  locale files.
- Don't bypass `StoreLimit` on any store-creation path, don't delete the last store, and don't
  skip the ownership check on store activation/edit/delete endpoints.
- Don't add un-scoped `marketplaceKeys()` calls. Store marketplace scoping belongs in
  `CabinetDataService::marketplaceKeys($seller)` and the request `marketplace()` methods.
- Don't change store `marketplace` semantics without considering that existing orders remain
  stored but are hidden for channels outside the new store marketplace.
- Don't use `open()` as the custom method name inside wrapper components that contain
  `x-ui.dialog`; `uiDialog` already exposes an `open` state property. Use `load()`/`prepare()`.

## Common Workflows

### Add a new cabinet page/section

1. Add the page route and API routes in `routes/web.php`; alias API controllers to avoid page/API
   class-name collisions.
2. Add a deterministic read service (or extend an existing one) under
   `app/Services/Cabinet/`, with explicit enums in `App\\Support\\Cabinet` if needed.
3. Add a filter request extending `CabinetFilterRequest` with local whitelists.
4. Add page-meta keys, menu items, icons and both locale files.
5. Add a page view using `x-cabinet.table-shell` and the appropriate summary component. For a
   page-specific summary use `cabinetSummary` + `x-cabinet.summary-cards`.
6. Add feature tests for rows, filters, sorting, pagination, tenant scope, validation,
   localization and page rendering.
7. Run tests, rebuild assets and do browser QA (desktop, dark, mobile).

### Add an async table

1. Add the service method returning display rows + `*_raw` fields.
2. Add the index request whitelist and API controller sort closures.
3. Add the Blade table-shell config (allowed sorts, filter keys, allowed filters, empty state).
4. Add local filter dropdowns using `x-ui.dropdown-menu`; wrap the item in
   `<div x-on:click="setFilter(...)">` so the item also closes.
5. Add pagination, search, sorting and page-size tests, plus a browser check.
6. Do not fork `cabinet-table.js` for a single table; extend the generic shell when possible.

### Add a review/alert demo mutation

1. Add a `CabinetDemoState` method keyed by seller ID.
2. Merge state in the read service before formatting.
3. Add a request (usually extending `CabinetFilterRequest` so global filter context is available
   for counters).
4. Add the POST route, controller response with `counters`, and CSRF-protected JS fetch.
5. Update the dialog, dispatch `cabinet-data-changed`, update `Alpine.store('cabinetCounters')`.
6. Add session-persistence, validation, tenant and counter tests.

### Add or change a store setting

1. Extend the `sellers` migration/model for store fields, or `users` for account-level fields.
2. Update `StoreRequest`, `StoreController`, the stores form/index and `StoreManagementTest`.
3. If the setting affects scoping (marketplace or similar), update
   `CabinetDataService::marketplaceKeys($seller)`, request `marketplace()` methods, the header
   filter config and `DemoDataService` together.
4. If the setting belongs to a store, keep it one-marketplace (required, no “All marketplaces”)
   and cover both a single-store request and the all-stores aggregate in tests.
5. Use `AvatarStore` for profile avatars only; store-avatar fields/upload are intentionally gone.
6. Run `migrate --force` (never `migrate:fresh`), then tests, `npm run build` and browser QA.

### Emulate additional store traffic

1. Use `DemoDataService::appendOrdersForSeller($store, $count)` to append orders with the
   store's marketplace, the existing `MP-{storeId}-{sequence}` number format, and dates up to
   the current date.
2. Run `php artisan demo:append-orders [--min=100 --max=500]` to append a different random count
   per current store; the command reports before/after totals.
3. Prefer this command for live demo data. Do not use `migrate:fresh`, `db:seed` or a data reset
   against the live MySQL database.

### Add a report type

1. Add a case to `App\Support\Cabinet\ReportType` and its labels/descriptions/sheet name in both
   locale files.
2. Add a row builder to `CabinetReportService` and route it from `exportRows()`.
3. Add count logic to `insights()` and a report card to `reports-summary.blade.php`.
4. Add an export test covering the new header and a CSV/XLSX download.

### Add/change a locale string

1. Edit `lang/en/mypolka.php` and `lang/ru/mypolka.php` (or matching framework file).
2. Use `__('mypolka....')` in Blade/PHP.
3. Keep validation attribute labels in the relevant FormRequest.
4. Add/adjust a localization test when the key is user-facing.

### Add an Ozon/WB sync type

1. Add the type to `config/ozon.php` under `sync.types` (enabled/frequency) and seed its
   settings rows for existing installations (`SettingsService::seedDefaults()`).
2. Implement the read service and map it in `OzonSyncRunner::execute()`.
3. Add type/mode/status translations if new labels are needed.
4. Add tests for dispatch, job success/failure/retry, scheduler due, duplicate-run protection and
   the store UI status.
5. Update `docs/ozon-integration-spec.md`, `ROADMAP.md`, `README.md` and this file.
