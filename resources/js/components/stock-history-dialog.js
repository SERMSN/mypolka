export default function stockHistoryDialog(config) {
    return {
        endpoint: config.endpoint,
        labels: config.labels ?? {},
        loading: false,
        error: "",
        history: null,
        controller: null,
        lastDetail: null,

        async load(detail) {
            this.lastDetail = detail;
            this.controller?.abort();

            const controller = new AbortController();
            this.controller = controller;
            this.loading = true;
            this.error = "";
            this.history = null;

            const params = new URLSearchParams(this.$store.cabinetFilter.queryString());
            params.set("warehouse", detail.warehouse?.id ?? detail.warehouse_id ?? "");
            params.set("scheme", detail.scheme || "fbs");

            const url = this.endpoint.replace(
                "__ID__",
                encodeURIComponent(detail.listing_id ?? detail.id),
            ) + `?${params.toString()}`;

            try {
                const response = await fetch(url, {
                    credentials: "same-origin",
                    signal: controller.signal,
                    headers: {
                        Accept: "application/json",
                        "X-Requested-With": "XMLHttpRequest",
                    },
                });

                if (! response.ok) {
                    this.error = response.status === 401
                        ? (this.labels.sessionExpired || this.labels.loadError)
                        : this.labels.loadError;

                    return;
                }

                const payload = await response.json();

                if (this.controller !== controller) {
                    return;
                }

                this.history = payload.data ?? null;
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

        retry() {
            if (this.lastDetail) {
                this.load(this.lastDetail);
            }
        },
    };
}
