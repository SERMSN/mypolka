# AGENTS.md — myPolka

> myPolka is a seller analytics dashboard for Wildberries, Ozon and Yandex Market.
> It is built on TailAdmin Free Laravel: Laravel 12, Blade, Tailwind CSS v4, Alpine.js, Vite and ApexCharts.

## Repo Map

```text
app/
├── Helpers/MenuHelper.php           # sidebar menu groups/items and inline SVG icons
├── Http/
│   ├── Controllers/                 # Auth, Dashboard, Orders, Locale, Profile, Api\OrderController
│   ├── Middleware/SetLocale.php     # session/cookie locale resolution
│   └── Requests/                    # auth/profile requests + OrderIndexRequest whitelist
├── Models/                          # User, Seller, Order, OrderItem
├── Services/DemoDataService.php     # deterministic demo workspace generator
├── Support/                         # Format, TwMerge, Ui\*Variants, AsChild
└── View/Components/                 # class-based Blade components

config/
├── app.php                          # available_locales = ['en', 'ru']
├── marketplaces.php                 # labels, brand colors and Tailwind dot classes
└── page-meta.php                    # route <title>/<meta description> translation keys

database/
├── migrations/                      # sellers, orders, order_items
└── seeders/                         # demo seller account and demo data

lang/
├── en.json                          # TailAdmin template strings (legacy)
├── en/                              # mypolka.php + auth/passwords/validation/pagination
└── ru/                              # same keys in Russian

public/
├── favicon.ico
└── assets/images/{logo,favicon}/    # myPolka SVG/PNG/ICO brand assets

resources/
├── css/app.css                      # Tailwind v4 theme, marketplace CSS variables, overrides
├── js/
│   ├── app.js                       # Alpine start, ordersTable registration, chart init
│   ├── components/                  # orders-table.js, chart modules, other client modules
│   └── ui/                          # Alpine behaviour for <x-ui.*> primitives
└── views/
    ├── layouts/                     # app, fullscreen, sidebar, header, head-meta
    ├── pages/                       # landing, auth, dashboard, orders, profile
    └── components/
        ├── ui/ common/ header/ svg/
        ├── brand/                   # logo and mark backed by public SVG assets
        ├── locale-switcher.blade.php
        └── main/
            ├── auth/shell.blade.php
            ├── landing/hero-preview.blade.php
            └── dashboard/seller/    # metrics, charts, orders-table, recent-orders

routes/web.php                       # pages, auth, /locale/{locale}, /orders, /api/orders, /profile
tests/Feature/                       # Pest feature tests (auth, API, pages, localization, brand)
```

## Application Routes

- `/` — landing page (guests and authenticated users).
- `/login`, `/register`, `/forgot-password`, `/reset-password/{token}` — auth flow.
- `/dashboard` — seller metrics, charts and the latest 10 orders.
- `/orders` — full Orders section (lazy table with sorting, filters and pagination).
- `/profile` — account/store settings and avatar.
- `/locale/{locale}` — switches UI language (`en` or `ru`).
- `/api/orders` — authenticated JSON endpoint used by `/orders`.

Page titles/descriptions are keyed in `config/page-meta.php` and rendered through
`layouts/head-meta.blade.php`.

## Stack

- **Laravel 12** / PHP 8.2+; the local Sail image uses PHP 8.4.
- **Blade**, **Tailwind CSS v4** (no `tailwind.config.js`), **Alpine.js 3**, **Vite 7**, **ApexCharts**.
- **MySQL 8**, Redis and Mailpit via Laravel Sail/Docker.
- **Pest** feature tests use in-memory SQLite; the running application uses MySQL.
- No React, Vue, Livewire or Inertia. Do not add Composer/NPM dependencies without approval.

## Conventions

- **New page**
  1. Add a route in `routes/web.php`.
  2. Add its title and description keys to `config/page-meta.php`.
  3. Create the view in `resources/views/pages/...` (seller pages extend `layouts.app`, auth/landing pages extend `layouts.fullscreen-layout`).
  4. Add the page title/breadcrumb translation keys to both locale files.
  5. Add it to `app/Helpers/MenuHelper.php` when it belongs in the sidebar.
- **New reusable component**
  - Feature component: `resources/views/components/main/<feature>/<name>.blade.php`, used as
    `<x-main.<feature>.<name> />`.
  - Generic primitive: `resources/views/components/ui/<name>.blade.php`.
  - Shared wrapper: `resources/views/components/common/<name>.blade.php`.
  - Always declare props with `@props([...])`.
- **New icons**: add `resources/views/components/svg/<name>.blade.php` and use `<x-svg.<name> />`.
  Sidebar icons are inline strings selected by `MenuHelper::getIconSvg()`.
- **Page structure**: seller pages start with `<x-common.page-breadcrumb ... />` and use the
  TailAdmin card/table primitives. The Orders page has a page-level heading and passes
  `:show-heading="false"` to the table component so the heading is not duplicated.
- **State management**: use component-local Alpine `x-data`; global theme state lives in
  `Alpine.store('theme')` in the layout. Do not reintroduce the old TailAdmin direction store.

## Localization

- Supported locales: `en` and `ru`, configured by `config('app.available_locales')`.
- Product copy lives in `lang/en/mypolka.php` and `lang/ru/mypolka.php`.
  Framework messages live in `lang/{en,ru}/{auth,passwords,validation,pagination}.php`.
  `lang/en.json` is retained only for TailAdmin template leftovers.
  Every new user-facing string must be added to both locale files; never hardcode UI copy.
- `App\Http\Middleware\SetLocale` resolves the locale from session, then the `locale` cookie,
  then the application default. It sets the PHP, Carbon and CarbonImmutable locales.
- `GET /locale/{locale}` validates against the configured locales, stores the choice in the
  session, queues a one-year cookie and redirects back.
- Language switchers:
  - `components/locale-switcher.blade.php` — compact globe dropdown on the landing/auth pages.
  - `components/header/user-dropdown.blade.php` — language submenu in the profile menu.
- Use `App\Support\Format` for localized numbers, currencies, percentages, dates and months.
  Client-side chart formatters use `Intl` with the locale passed from Blade.
- `resources/views/layouts/head-meta.blade.php` resolves page meta translation keys; the
  `<html lang="...">` attribute comes from the active locale.
- Use `__('mypolka....')` in Blade and PHP. Validation attribute labels belong in the
  request's `attributes()` method and use `mypolka.fields.*`.
- The app renders `dir="ltr"` for both supported locales. Keep RTL-safe logical CSS
  properties in reusable TailAdmin components so future RTL support remains possible.

## Async orders architecture (important)

### Backend

- Endpoint: `GET /api/orders`, named `api.orders`, in the authenticated web route group
  (`routes/web.php`). Keep it in the web group so session auth, CSRF middleware context and
  `SetLocale` are applied; do not move it to `routes/api.php` without adding those concerns.
- `Api\OrderController@index` scopes orders through `$request->user()->ensureSeller()`.
- `OrderIndexRequest` whitelists:
  - `sort`: `date`, `number`, `marketplace`, `total`, `status`
  - `dir`: `asc`, `desc`
  - `page`: positive integer; pages past the end are clamped to the last page
  - `per_page`: `10`, `30`, `50`, `100`, `500` (default `10`)
  - `status`: `processing`, `shipped`, `delivered`, `cancelled`, `returned`
  - `marketplace`: keys of `config/marketplaces.php`
- Sort keys map to columns in `Api\OrderController::SORT_COLUMNS`; never pass a raw client
  sort field to the query builder.
- Page-size constants live on `App\Models\Order`:
  `PER_PAGE_OPTIONS` and `DEFAULT_PER_PAGE`. The API, UI options and tests all use them.
- The JSON response has three sections:
  - `data` — ready-to-display rows: order number/customer, `date`, marketplace
    `{key,label,dot_class}`, first product, translated `more` label, items count, total and
    status `{key,label,badge_class}`;
  - `meta` — pagination info, localized summary, page window, previous/next flags;
  - `state` — canonical `sort`, `dir`, `page`, `per_page`, filters and a shareable `url`.
- Status labels come from `Order::STATUSES` translation keys; badge classes come from
  `App\Support\Ui\BadgeVariants`; marketplace labels/colors/dots come from
  `config/marketplaces.php`.
- Do not change the status list without updating `Order::STATUSES`, `Order::BILLABLE_STATUSES`
  if applicable, translations and tests. A display-only change should not require a migration;
  never run `migrate:fresh` against the live MySQL database.

### Frontend

- Full Orders UI: route `/orders` → `OrdersController@index` → `pages/orders.blade.php` →
  `components/main/dashboard/seller/orders-table.blade.php`.
- The table Blade component renders its behavior config with `Js::from(...)` into
  `x-data="ordersTable(...)"`. It does not hardcode the endpoint in JS.
- Alpine component: `resources/js/components/orders-table.js`, registered as
  `Alpine.data('ordersTable', ordersTable)` in `resources/js/app.js`.
  - `boot()` reads URL state and fetches; `fetchOrders()` uses `AbortController` to cancel
    stale requests, clears errors, shows the skeleton (`loading`) and handles race conditions.
  - Network/server errors set a translated error string and expose a Retry button;
    `catch` never displays raw browser error strings.
  - Successful responses update rows, meta, state and the URL.
- Filters use `x-ui.dropdown-menu`; the trigger wraps `x-ui.button` via `as-child`.
  Each filter item is recursively closed by `x-ui.dropdown-menu.item`, so wrap items in a
  `<div x-on:click="setFilter(...)">` to add the filter action alongside the menu close.
- Filter chips use `x-ui.badge`; sorting headers show `aria-sort`; pagination uses
  `x-ui.pagination` with `ButtonVariants` classes.
- Page-size selector is a native styled `<select name="per_page">` inside the table toolbar
  with `x-model.number="perPage"` and `x-on:change="setPerPage($event.target.value)"`.
  Reading the event target explicitly avoids ordering surprises from `x-model`. It resets
  `page` to 1 and preserves filters/sort. Do not use the generic `<x-ui.select>` here without
  revalidating its ability to sync programmatic state changes.
- URL state is canonical:
  - `boot()` reads `sort`, `dir`, `page`, `per_page`, `status`, `marketplace`;
  - the first fetch uses `replaceState`;
  - user actions use `pushState`;
  - Retry uses `replaceState`;
  - the window `popstate` listener calls `readUrl()` and `fetchOrders('none')`, so browser
    Back/Forward refetches without adding history entries.
  - Keep query parameter names stable; they are part of shared/bookmarked URLs.
- Filters, sorting, pagination and page size live only in `/orders`. The dashboard does not
  render `ordersTable` and has no filter/pagination controls.

### Dashboard vs Orders page

- `/dashboard` shows metrics, charts and **only the latest 10 orders**.
  `DashboardController` queries the seller's orders with `with('items')`, orders by
  `ordered_at desc, id desc` and limits the result with `Order::DEFAULT_PER_PAGE`. It passes
  them to the server-rendered `components/main/dashboard/seller/recent-orders.blade.php`.
- The dashboard recent-orders card is intentionally static: no async fetch, no filters,
  no sortable headers, no pagination, no page-size selector. Keep the "All orders" link to
  `/orders`. If the full table is needed, navigate to `/orders`; do not reintroduce it on
  the dashboard.
- The full table component is still reused for `/orders` via `:show-heading="false"`; the
  Orders page provides its own heading and subtitle.

### When changing the orders feature

1. Update `OrderIndexRequest` rules and `OrderIndexRequest::attributes()`.
2. Update `Api\OrderController` sort map, transform, meta/state and URL generation.
3. Update `resources/js/components/orders-table.js` and the Blade toolbar/select/config.
4. Update `tests/Feature/OrderApiTest.php`, `tests/Feature/OrdersPageTest.php`,
   `tests/Feature/DashboardTest.php` and any localization tests affected.
5. Run tests, rebuild assets and verify the endpoint and browser interactions.

## Styling and theming

- Tailwind CSS v4 is configured only in `resources/css/app.css`; never create
  `tailwind.config.js`.
- Use theme tokens (`brand`, `gray`, `success`, `error`, `warning`, typography, shadows)
  and include `dark:` variants on every styled element.
- Marketplace brand colors are single-sourced:
  - labels/colors/dot classes: `config/marketplaces.php`;
  - CSS variables: `--color-marketplace-*` in `resources/css/app.css`;
  - dots use `dot_class` (`bg-marketplace-*`) from config or the API;
  - ApexCharts series receive the colors from config/Blade JSON, never a separate palette.
  Landing legend dots and chart series must stay in sync.
- The landing preview and Orders filter options are generated from the same config.
- Do not hardcode marketplace colors in Blade/JS. The TailAdmin brand blue may be used for
  non-marketplace charts (`#465FFF`), matching the theme's `brand` token.
- Brand logo/favicon assets live in `public/assets/images/{logo,favicon}/` and are loaded via
  `asset()`. Logo components are in `resources/views/components/brand/`.
- Keep the page layouts' `<html lang>`/`dir`, favicon links and theme store intact.

## RTL and layout

- Use logical properties (`ms-*`, `me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`, `text-start`,
  `text-end`) and flip directional icons with `rtl:rotate-180` / `rtl:-scale-x-100`.
- Preserve the TailAdmin off-canvas drawer translation classes
  (`max-xl:-translate-x-full max-xl:rtl:translate-x-full`).
- The old TailAdmin “language” implementation (direction-only store and localStorage) is
  intentionally removed. The locale switcher changes real UI language; it does not alter
  direction.

## Component and Alpine rules

- Use `x-cloak` for initial-hide elements and keep the `[x-cloak]` rule in the layout.
- Avoid redundant click handlers on the same control; in particular, do not attach a second
  filter action to an `x-ui.dropdown-menu.item` directly (it already triggers `closeAll()`).
- `x-ui.dropdown-menu.trigger as-child` works with `x-ui.button`; preserve the child's
  accessible label.
- Initialize ApexCharts from modules in `resources/js/components/chart/` and handle the
  `theme-changed` event; read config from `data-config` JSON and pass locale/formatters.
- Keep UI strings out of JS modules. Pass translated labels through Blade-generated config.

## Don'ts

- Don't add Composer/NPM dependencies without asking.
- Don't hardcode user-facing strings, error messages, aria labels or empty states in Blade/JS;
  add translation keys to both `lang/en/mypolka.php` and `lang/ru/mypolka.php` (or the matching
  framework language file).
- Don't add UI strings only to `lang/en.json`; that file is legacy template content.
- Don't reintroduce the old full orders table with filters/pagination on `/dashboard`.
- Don't alter sort/filter/page-size whitelists in only one layer; backend request, controller,
  frontend config/JS and tests must agree.
- Don't run `migrate:fresh`/`db:seed` against the live MySQL database: it already contains
  seller data. Use migrations or targeted updates.
- Don't commit `.env`, private keys, `vendor/`, `node_modules/`, `public/build/` or uploaded
  storage files. They are ignored intentionally.
- Don't create a `tailwind.config.js` and don't inline CSS when Tailwind tokens/utilities exist.
- Don't edit vendor code or the upstream TailAdmin template directly for app features.

## Common workflows

### Add a new admin page

1. Add route in `routes/web.php`.
2. Add page-meta keys in `config/page-meta.php`.
3. Create `resources/views/pages/<name>.blade.php`.
4. Add page components under `resources/views/components/main/...`.
5. Add translations to both locale files.
6. Add the sidebar item in `MenuHelper::getMainNavItems()`.
7. Run the tests and `npm run build`.

### Add a new Blade component

1. Create the component under `resources/views/components/...`.
2. Declare props with `@props`.
3. Translate all visible text via `mypolka.*` keys.

### Add/change a locale string

1. Edit `lang/en/mypolka.php` and `lang/ru/mypolka.php` (or matching framework file).
2. Use `__('mypolka....')` in Blade/PHP.
3. Keep validation attribute labels in the relevant FormRequest.
4. Add/adjust a localization test when the key is user-facing.

### Add an async table feature

1. Extend the API whitelist (`OrderIndexRequest`) and sort map/meta/state.
2. Extend the Blade config and `orders-table.js`; keep URL state and AbortController logic.
3. Update chips/aria labels via translation keys.
4. Add API and page tests; rebuild assets; verify Back/Forward, reload and a filtered URL.

## Verification commands

Use the Sail containers in this environment:

```bash
./vendor/bin/sail artisan test          # Pest feature suite (in-memory SQLite)
npm run build                           # Vite production build; must succeed
./vendor/bin/sail artisan route:list    # check routes and names
```

- Run the test suite after backend/request/translation changes.
- Rebuild assets after Blade/Tailwind class or JS changes.
- Manually verify `/orders` and `/dashboard` in a browser when touching the async table:
  initial load, per-page change, filters, sorting, pagination, URL reload, Back/Forward,
  error/retry, and both locales/themes.
- Keep `storage/logs/laravel.log` empty for the normal flows.
- Tests use SQLite; do not point them at MySQL. The Docker stack and demo database should
  remain running for manual checks.

## Notes on the current implementation

- The seeder creates `demo@mypolka.test` / `password`; new registrations get deterministic
  demo orders via `DemoDataService`.
- Existing seller data in MySQL must be preserved.
- Demo credentials and setup instructions live in `README.md`.
