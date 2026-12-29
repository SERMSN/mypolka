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

### Remaining roadmap

- Real Wildberries and Yandex Market API integration
- Production hardening: backups, monitoring, CI and deployment

Keep this file, `AGENTS.md` and `README.md` in sync when the roadmap changes.
