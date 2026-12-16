import { destroyChart } from "./chart/helpers";
import sellerOverviewChart from "./chart/dashboard/seller-overview-chart";

const emptyMetric = () => ({ value: "", change: null, direction: "up", meta: "" });

const emptyGroup = () => ({ count: "0", count_raw: 0, share: 0, share_formatted: "0%" });

export default function cabinetOverview(config) {
    return {
        endpoint: config.endpoint,
        labels: config.labels ?? {},
        loading: true,
        error: "",
        controller: null,
        chartTab: "revenue",
        showPrevious: true,
        meta: {},
        metrics: {
            revenue: emptyMetric(),
            orders: emptyMetric(),
            average: emptyMetric(),
            net_profit: emptyMetric(),
        },
        revenueChart: null,
        attention: { total: 0, items: [] },
        channels: { total: "", total_raw: 0, segments: [] },
        ads: {
            spend: "",
            spend_raw: 0,
            drr: "",
            drr_raw: 0,
            threshold: 25,
            tone: "green",
            gauge_percent: 0,
        },
        stocks: {
            available: "",
            available_raw: 0,
            in_transit: "",
            in_transit_raw: 0,
            deficit: "",
            deficit_raw: 0,
            average_days: "",
            average_days_raw: 0,
        },
        goal: {
            target: "",
            target_raw: 0,
            revenue: "",
            revenue_raw: 0,
            percent: 0,
            remaining: "",
            month: "",
            has_goal: false,
        },
        abc: {
            a: emptyGroup(),
            b: emptyGroup(),
            c: emptyGroup(),
            total: "",
            top: [],
            has_data: false,
        },
        changeFeed: [],
        topProducts: [],
        revenueStructure: { total: "", total_raw: 0, segments: [] },
        stores: { accounts_count: 0, rows: [] },

        boot() {
            this.fetchOverview();
        },

        async fetchOverview() {
            this.controller?.abort();

            const controller = new AbortController();
            this.controller = controller;
            this.loading = true;
            this.error = "";

            const query = this.$store.cabinetFilter.queryString();
            const url = query ? `${this.endpoint}?${query}` : this.endpoint;

            try {
                const response = await fetch(url, {
                    credentials: "same-origin",
                    signal: controller.signal,
                    headers: {
                        Accept: "application/json",
                        "X-Requested-With": "XMLHttpRequest",
                    },
                });

                if (!response.ok) {
                    if (response.status === 401) {
                        this.error = this.labels.sessionExpired || this.labels.loadError;

                        return;
                    }

                    let message = this.labels.loadError;

                    try {
                        const payload = await response.json();
                        message = payload?.message || message;
                    } catch {
                        // Keep the translated fallback for non-JSON failures.
                    }

                    this.error = message;

                    return;
                }

                const payload = await response.json();

                if (this.controller !== controller) {
                    return;
                }

                const data = payload.data ?? {};

                this.metrics = { ...this.metrics, ...(data.metrics ?? {}) };
                this.revenueChart = data.revenue_chart ?? null;
                this.attention = data.attention ?? { total: 0, items: [] };
                this.channels = data.channels ?? { total: "", total_raw: 0, segments: [] };
                this.ads = { ...this.ads, ...(data.ads ?? {}) };
                this.stocks = { ...this.stocks, ...(data.stocks ?? {}) };
                this.goal = { ...this.goal, ...(data.goal ?? {}) };
                this.abc = {
                    ...this.abc,
                    ...(data.abc ?? {}),
                    has_data: Number(data.abc?.a?.count_raw ?? 0)
                        + Number(data.abc?.b?.count_raw ?? 0)
                        + Number(data.abc?.c?.count_raw ?? 0) > 0,
                };
                this.changeFeed = data.change_feed ?? [];
                this.topProducts = data.top_products ?? [];
                this.revenueStructure = data.revenue_structure ?? { total: "", total_raw: 0, segments: [] };
                this.stores = data.stores ?? { accounts_count: 0, rows: [] };
                this.meta = payload.meta ?? {};
                this.loading = false;

                await this.$nextTick();

                if (this.controller === controller) {
                    this.renderRevenueChart();
                }
            } catch (exception) {
                if (exception?.name === "AbortError") {
                    return;
                }

                this.error = this.labels.loadError;
            } finally {
                if (this.controller === controller) {
                    this.loading = false;
                }
            }
        },

        onFilterChanged() {
            this.fetchOverview();
        },

        retry() {
            this.fetchOverview();
        },

        setChartTab(tab) {
            if (this.loading || !["revenue", "profit"].includes(tab) || this.chartTab === tab) {
                return;
            }

            this.chartTab = tab;
            this.renderRevenueChart();
        },

        togglePrevious() {
            if (this.loading) {
                return;
            }

            this.showPrevious = !this.showPrevious;
            this.renderRevenueChart();
        },

        hasRevenueChartData() {
            return Boolean(this.revenueChart?.has_data);
        },

        renderRevenueChart() {
            const el = this.$refs.revenueChart;

            if (!el) {
                return;
            }

            if (!this.hasRevenueChartData()) {
                destroyChart(el);

                return;
            }

            const data = this.revenueChart;
            const metric = this.chartTab === "profit" ? "profit" : "revenue";
            const current = data.current?.[metric] ?? [];
            const previous = this.showPrevious ? (data.previous?.[metric] ?? []) : [];

            el.dataset.config = JSON.stringify({
                categories: data.categories ?? [],
                current,
                previous,
                currentName: data.labels?.[metric] ?? "",
                previousName: data.labels?.previous ?? "",
                locale: data.locale ?? this.meta.locale ?? document.documentElement.lang,
                currentColor: metric === "profit" ? "#12B886" : "#465FFF",
                previousColor: metric === "profit" ? "#94A3B8" : "#12B886",
            });

            sellerOverviewChart(el);
        },

        formatCompactCurrency(value) {
            return new Intl.NumberFormat(this.meta.locale || document.documentElement.lang || "en", {
                style: "currency",
                currency: "RUB",
                notation: "compact",
                maximumFractionDigits: 1,
            }).format(Number(value) || 0);
        },

        donutStyle(segments) {
            const items = (segments ?? []).filter((segment) => Number(segment.percent) > 0);
            const total = items.reduce((sum, segment) => sum + Number(segment.percent), 0);

            if (total <= 0) {
                return { background: "conic-gradient(rgba(148, 163, 184, 0.25) 0 100%)" };
            }

            let cursor = 0;
            const stops = items.map((segment) => {
                const start = cursor;
                cursor += (Number(segment.percent) / total) * 100;

                return `${segment.color} ${start}% ${cursor}%`;
            });

            return { background: `conic-gradient(${stops.join(", ")})` };
        },

        adsGaugeStyle() {
            const value = Math.min(100, Math.max(0, Number(this.ads.gauge_percent) || 0));
            const color = this.ads.tone === "red" ? "#F04438" : (this.ads.tone === "amber" ? "#F79009" : "#12B886");

            return {
                background: `conic-gradient(${color} ${value}%, rgba(148, 163, 184, 0.25) 0 100%)`,
            };
        },
    };
}
