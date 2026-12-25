/**
 * Async summary cards and CSS donut shared by Products, Stocks and Finance.
 */
export default function cabinetInsights(config) {
    return {
        endpoint: config.endpoint,
        labels: config.labels ?? {},
        loading: true,
        error: "",
        controller: null,
        cards: [],
        donut: {
            title: "",
            total: "",
            labels: [],
            series: [],
            colors: [],
            segments: [],
        },
        details: {
            title: "",
            subtitle: "",
            total: "",
            items: [],
            empty: "",
        },

        boot() {
            this.fetchInsights();
        },

        async fetchInsights() {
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

                this.cards = payload.data?.cards ?? [];
                this.donut = payload.data?.donut ?? this.donut;
                this.details = payload.data?.details ?? this.details;
                this.loading = false;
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
            this.fetchInsights();
        },

        retry() {
            this.fetchInsights();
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
