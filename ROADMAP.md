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

## Stage 4 — in progress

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

### Remaining Ozon stages

- Ozon orders, returns and finance (Stage 4.2)
- Ozon advertising (Stage 4.3)
- Ozon reviews and product cards (Stage 4.4)
- Ozon history, real alerts and operations (Stage 4.5)
- Real Wildberries and Yandex Market API integration
- Production hardening: backups, monitoring, CI and deployment
- Tariffs and subscriptions on top of the existing `StoreLimit` hook

Keep this file, `AGENTS.md` and `README.md` in sync when the roadmap changes.
