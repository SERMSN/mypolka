export default function unitEconomicsDetailDialog(config) {
    return {
        endpoint: config.endpoint,
        labels: config.labels ?? {},
        loading: false,
        error: "",
        product: null,
        controller: null,
        lastId: null,
        mode: "period",

        async load(id) {
            this.lastId = id;
            this.controller?.abort();

            const controller = new AbortController();
            this.controller = controller;
            this.loading = true;
            this.error = "";
            this.product = null;
            this.mode = "period";

            const query = this.$store.cabinetFilter.queryString();
            const url = this.endpoint.replace("__ID__", encodeURIComponent(id))
                + (query ? `?${query}` : "");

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
                    this.error = response.status === 401
                        ? (this.labels.sessionExpired || this.labels.loadError)
                        : this.labels.loadError;

                    return;
                }

                const payload = await response.json();

                if (this.controller !== controller) {
                    return;
                }

                this.product = payload.data ?? null;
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

        ringStyle(rows) {
            if (! Array.isArray(rows) || rows.length === 0) {
                return "";
            }

            let offset = 0;
            const stops = rows.map((row) => {
                const start = offset;
                offset += Number(row.width ?? 0);

                return `${row.color} ${start}% ${offset}%`;
            });

            return `background: conic-gradient(${stops.join(", ")})`;
        },

        activeChart() {
            if (! this.product) {
                return { bars: [], baseline: 50 };
            }

            return this.mode === "unit"
                ? this.product.waterfall_unit
                : this.product.waterfall_period;
        },

        retry() {
            if (this.lastId) {
                this.load(this.lastId);
            }
        },
    };
}
