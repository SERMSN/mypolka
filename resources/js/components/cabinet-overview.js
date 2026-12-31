const emptyMetric = () => ({ value: "", change: null, direction: "up", meta: "" });

const emptyGroup = () => ({ count: "0", count_raw: 0, share: 0, share_formatted: "0%" });

export default function cabinetOverview(config) {
    return {
        endpoint: config.endpoint,
        labels: config.labels ?? {},
        loading: true,
        widgetsLoading: true,
        error: "",
        widgetsError: "",
        controller: null,
        widgetsController: null,
        chartRenderToken: 0,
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
            this.fetchCore();
        },

        notifyCoreSettled() {
            window.dispatchEvent(new CustomEvent("cabinet-overview-core-settled"));
        },

        sectionUrl(section) {
            const params = new URLSearchParams(this.$store.cabinetFilter.queryString());
            params.set("section", section);

            return `${this.endpoint}?${params.toString()}`;
        },

        async fetchCore() {
            this.controller?.abort();
            this.widgetsController?.abort();

            const controller = new AbortController();
            this.controller = controller;
            this.loading = true;
            this.widgetsLoading = true;
            this.error = "";
            this.widgetsError = "";

            try {
                const response = await fetch(this.sectionUrl("core"), {
                    credentials: "same-origin",
                    signal: controller.signal,
                    headers: {
                        Accept: "application/json",
                        "X-Requested-With": "XMLHttpRequest",
                    },
                });

                if (!response.ok) {
                    this.widgetsLoading = false;

                    if (this.controller === controller) {
                        this.notifyCoreSettled();
                    }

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
                this.changeFeed = data.change_feed ?? [];
                this.meta = payload.meta ?? {};
                this.loading = false;
                this.notifyCoreSettled();

                await this.$nextTick();

                if (this.controller === controller) {
                    this.renderRevenueChart();
                    this.fetchWidgets();
                }
            } catch (exception) {
                if (exception?.name === "AbortError") {
                    return;
                }

                this.widgetsLoading = false;
                this.error = this.labels.loadError;

                if (this.controller === controller) {
                    this.notifyCoreSettled();
                }
            } finally {
                if (this.controller === controller) {
                    this.loading = false;
                }
            }
        },

        async fetchWidgets() {
            this.widgetsController?.abort();

            const controller = new AbortController();
            this.widgetsController = controller;
            this.widgetsLoading = true;
            this.widgetsError = "";

            try {
                const response = await fetch(this.sectionUrl("widgets"), {
                    credentials: "same-origin",
                    signal: controller.signal,
                    headers: {
                        Accept: "application/json",
                        "X-Requested-With": "XMLHttpRequest",
                    },
                });

                if (!response.ok) {
                    if (response.status === 401) {
                        this.widgetsError = this.labels.sessionExpired || this.labels.loadError;

                        return;
                    }

                    let message = this.labels.loadError;

                    try {
                        const payload = await response.json();
                        message = payload?.message || message;
                    } catch {
                        // Keep the translated fallback for non-JSON failures.
                    }

                    this.widgetsError = message;

                    return;
                }

                const payload = await response.json();

                if (this.widgetsController !== controller) {
                    return;
                }

                const data = payload.data ?? {};

                this.attention = data.attention ?? { total: 0, items: [] };
                this.channels = data.channels ?? { total: "", total_raw: 0, segments: [] };
                this.ads = { ...this.ads, ...(data.ads ?? {}) };
                this.stocks = { ...this.stocks, ...(data.stocks ?? {}) };
                this.abc = {
                    ...this.abc,
                    ...(data.abc ?? {}),
                    has_data: Number(data.abc?.a?.count_raw ?? 0)
                        + Number(data.abc?.b?.count_raw ?? 0)
                        + Number(data.abc?.c?.count_raw ?? 0) > 0,
                };
                this.topProducts = data.top_products ?? [];
                this.revenueStructure = data.revenue_structure ?? { total: "", total_raw: 0, segments: [] };
                this.stores = data.stores ?? { accounts_count: 0, rows: [] };
                this.widgetsLoading = false;
            } catch (exception) {
                if (exception?.name === "AbortError") {
                    return;
                }

                this.widgetsError = this.labels.loadError;
            } finally {
                if (this.widgetsController === controller) {
                    this.widgetsLoading = false;
                }
            }
        },

        onFilterChanged() {
            this.fetchCore();
        },

        retry() {
            this.fetchCore();
        },

        retryWidgets() {
            this.fetchWidgets();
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

        async renderRevenueChart() {
            const el = this.$refs.revenueChart;
            const token = ++this.chartRenderToken;

            if (!el) {
                return;
            }

            if (!this.hasRevenueChartData()) {
                if (el.dataset.chartMounted === "true") {
                    const { destroyChart } = await import("./chart/helpers");

                    destroyChart(el);
                    delete el.dataset.chartMounted;
                } else {
                    el.innerHTML = "";
                }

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
                currentColor: metric === "profit" ? "#12B886" : "accent",
            });

            const { default: sellerOverviewChart } = await import("./chart/dashboard/seller-overview-chart");

            if (token !== this.chartRenderToken) {
                return;
            }

            if (! await this.waitForChartVisibility(el, token)) {
                return;
            }

            sellerOverviewChart(el);
            el.dataset.chartMounted = "true";
        },

        async waitForChartVisibility(el, token) {
            for (let attempt = 0; attempt < 20; attempt++) {
                if (token !== this.chartRenderToken || this.$refs.revenueChart !== el) {
                    return false;
                }

                if (el.offsetWidth > 0 && getComputedStyle(el).display !== "none") {
                    return true;
                }

                await new Promise((resolve) => requestAnimationFrame(resolve));
            }

            return false;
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

    };
}
