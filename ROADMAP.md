# myPolka roadmap

## Stage 1 — closed

- Overview and dashboard widgets
- Orders (table and KPI cards)
- Products
- Stocks
- Finance

## Stage 2 — closed

- Advertising
- Prices
- Reviews
- Alerts

## Stage 3 — closed

- Unit economics
- Product cards
- Reports (orders, products, finance; CSV and XLSX)

## Stage 4 — closed

### Stage 4.0 — closed

- Ozon Seller/Performance credentials, connection state and store data source
- Connection check: `/v1/roles`, `/v1/seller/info`, Performance token and campaigns
- Database queue worker and scheduler, `sync_runs`/`sync_errors`, progress and error state in the store UI
- Retry/backoff, `Retry-After`, per-store rate limiting and duplicate-run protection

### Stage 4.1 — closed

- Ozon catalog sync into `products`
- Current prices and daily price snapshots (`/v5/product/info/prices`)
- Stock totals, FBS/FBO warehouse stock and FBO analytics, with current stock snapshots
- Multi-warehouse Stocks page, real price history on Prices and updated KPI cards

### Stage 4.2 — closed

- Ozon FBS/FBO posting sync into `orders`/`order_items` with posting, order, status and item financial data
- Returns sync into `marketplace_returns`, linked to postings; full returns update order status
- Accrual finance and balance sync into `finance_accruals`, `finance_accrual_types` and `finance_balances`
- Orders, Finance, Dashboard and Unit Economics read real Ozon postings; Finance uses actual accrual rows

### Stage 4.3 — closed

- Ozon Performance token, campaign list and asynchronous statistics reports
- Report windows split by 62 days, daily grouping, CSV/ZIP parsing into `ad_campaigns`/`ad_campaign_stats`
- Campaign type/status/budget/payment mapping; Advertising page uses real Ozon campaigns and metrics
- Actual Ozon ad spend in Dashboard and Unit Economics (allocated by product revenue)

### Stage 4.4 — closed

- Ozon review list, comments and seller replies (`/v2/review/list`, `/v1/review/comment/list`, `/v1/review/comment/create`)
- Reviews and comments stored in `marketplace_reviews`/`marketplace_review_comments`; answered state from published owner comments
- Subscription-restricted reviews marked unavailable without failing the whole store sync
- Reviews page uses real Ozon reviews and comments; replies are sent to Ozon and persisted locally
- Ozon product cards use real catalog, attributes, content rating and media flags; checks adapted to Ozon data (no SEO/cost checks)

### Stage 4.5 — closed

- Stock history from Ozon snapshots on the Stocks page (price history was already available)
- Real Ozon alert sources: stock, high DRR, unanswered reviews, price drops and actual sync failures
- Persistent Ozon alert resolutions; demo resolutions stay session-scoped
- Sync operations page with role-method diagnostics, review API access, run metrics, error categories, retry and full reconciliation
- Periodic reconciliation mode and error classification (`credentials`, `permission`, `subscription`, `rate_limit`, `server`, `network`, `request`)

## Stage 8 — in progress

### Stage 8.0 — closed

- Database-backed business settings (`settings` table) with runtime config overlay
- Settings service and provider for future admin management
- Existing marketplace, store, Ozon sync and cabinet business settings migrated to DB
- Subscription plans (`subscription_plans` table), seeded trial/start/standard/pro plans
- Subscription/trial defaults in DB: trial days, expired visible products and annual discount

### Stage 8.1 — closed

- `subscriptions` table with one current subscription per account
- 14-day trial created on registration with the hidden trial plan
- Existing accounts receive `standard` for one month from the backfill migration
- Subscription activation, extension, switching and calendar-period expiry service
- Effective status and days-remaining helpers for trial, active and expired states

### Stage 8.2 — closed

- Plan-aware store limit and marketplace limit in `StoreLimit`
- Trial: 1 store and 1 marketplace; start: 1/1; standard: 2/2; pro: 10 stores and 3 marketplaces
- Store creation respects both limits, with distinct store/marketplace error messages
- Store form disables marketplaces that are no longer available and shows the current limit
- Stores page shows current store and marketplace usage
- `users.store_limit` remains a manual override; accounts without a subscription keep the
  legacy configured fallback

### Stage 8.3 — closed

- Account-wide product limit from the active plan; trial remains unlimited
- Product visibility uses the first N products by stable listing ID; data is never deleted
- Expired subscriptions expose only the configured two-product teaser
- Catalog, orders, finance, reviews, reports and exports are scoped to visible products
- Global paywall banner for expired subscriptions and a limit banner for active plans
- Product tables and related tables show locked counts and a blurred locked-products preview
- Products API exposes only visible products and returns locked/total metadata

### Stage 8.4 — closed

- Public landing pricing section reads public plans from MySQL
- Monthly and annual prices with the configured annual discount and trial note
- Profile subscription card with current plan, status, expiry, days left and plan limits
- Plan selection page with monthly/annual activation and extension buttons
- Immediate plan activation/extension without payment; no admin UI in this stage

### Remaining Stage 8 work

- Admin UI for settings and plans
- Payment provider integration remains a future phase

### Wildberries mock API — Stage 4 (advertising, feedbacks and item rating)

- Standalone `mock-wb` service in the Sail network with its own SQLite volume
- Host aliases for Common, Content, Prices, Marketplace, Analytics, Finance, Promotion, Feedbacks, Returns and Statistics APIs
- JWT tokens with WB category/type/read-only claims and two profiles (full Personal and limited read-only Base)
- Health/reset, `/ping`, `/api/v1/seller-info`, token CLI and tests
- `WB Home Mock`: 100 cards, 100 prices, 2 seller warehouses, 3 WB warehouses, 500 current stock rows and 7 days of stock history
- Content cards/categories/characteristics/brands, prices and FBS/FBO stock endpoints
- FBS orders, order-feed, finance v1 reports/details, balance and buyer return claims
- Advertising campaigns, flat statistics, actual spend, budgets and balance; feedbacks/counts/archive/replies and item-rating
- `WB Home Mock` activity: 659 orders in order-feed (472 FBS), 34 finance reports, 1 156 details, 85 return claims, 4 ad campaigns, 1 080 ad-stat rows, 200 feedbacks, 100 item ratings and a seller balance
- `WB Limited Mock` intentionally has no catalog/order/finance data and no Analytics/Finance/Returns/Promotion/Feedbacks

### Wildberries app integration — Stage 5 (closed)

- WB store connection: API token, `/ping`, `/api/v1/seller-info`, JWT category and expiry decoding
- `data_source = wb`; store form, connection panel, check/sync/operations and admin support
- Sync types: catalog, prices, stocks, orders, returns, finance, advertising, reviews, ratings
- Queue/scheduler: `wb:sync-dispatch`, `wb:sync-catalog`, `RunWbSync`, retries, reconciliation
- WB rows in products, prices, stocks, orders, returns, finance, advertising and reviews tables
- Cabinet pages, unit economics, product cards, alerts, counters and reports read WB data
- WB review replies through `/api/v1/feedbacks/answer`
- Local mock-wb base URLs via `WB_*_API_URL`; production defaults use WB domains
- Stage 5 spec: `docs/wb-integration-spec.md`

### Remaining roadmap

- Yandex Market API integration
- Production hardening: backups, monitoring, CI and deployment
- Production hardening: backups, monitoring, CI and deployment

## Admin panel — in progress

### Admin 1.0 — closed

- Separate `admin` guard, `admins` table, admin login/logout and Russian default locale
- Role foundation with seeded `super_admin` role and permission checks
- Admin audit log table and login/logout auditing
- Separate TailAdmin-style admin layout, sidebar and header
- Basic admin dashboard with account, store, subscription, product and sync-error metrics
- `admin:create` command for provisioning super administrators

### Admin 1.1 — closed

- Users list with search, filters and pagination
- User card with subscription, usage, stores and manual store-limit override
- Seller blocking/unblocking with login protection and audit logging
- Stores list with search, marketplace and connection filters
- Store card with owner, subscription, connection diagnostics and read-only API credentials
- Ozon check connection, catalog sync, retry and reconciliation actions from the admin panel
- Admin audit entries for user, store and sync actions

### Admin 1.2 — closed

- Public plan CRUD with RU/EN names and descriptions
- Plan price, store/marketplace/product limits, visibility, activity and sort order
- Protection against deleting used or system plans
- Subscriptions list with search, plan, status, expiring and source filters
- Subscription card with status, period, source, dates and remaining days
- Manual plan assignment, plan switching, extension, end-date changes and revocation
- Required reasons and audit entries for subscription actions

### Admin 1.3 — closed

- Settings overview with marketplace, store, Ozon, cabinet and subscription groups
- Global settings search by label and technical key
- Grouped settings pages with human-readable labels and typed inputs
- Type-aware validation for booleans, integers, floats, strings, URLs, colors and JSON
- Runtime config application after saving settings
- Per-setting reset to the original config default
- Audit entries for settings updates and resets

### Admin 1.4 — closed

- Global Ozon sync monitor across all stores with store, run and error tables
- Filters by store, connection state, run status and run type
- Global retry action for failed/partial runs
- Scheduler heartbeat stored in cache for health checks
- System health page with application, database, queue, cache, storage, scheduler,
  last sync and failed-job diagnostics
- Theme initialization moved to the document head for all layouts to prevent dark-mode flashes

### Admin 1.5 — closed

- Administrators list, search, create, edit, activate/deactivate and delete
- Optional password reset for administrators
- Protection against removing, deactivating or demoting the current/last super administrator
- Audit list with administrator, action and date filters
- Audit entry detail with reason, IP, user-agent and stored JSON changes
- Seller impersonation from the user card, with a seller-cabinet banner and return action
- Impersonation audit entries and cleanup on admin/seller logout
- Completed admin sidebar without placeholder sections

### Next admin work

- Role/permission editor and additional admin roles when needed
- Payment provider management when payments are added

Keep this file, `AGENTS.md` and `README.md` in sync when the roadmap changes.
