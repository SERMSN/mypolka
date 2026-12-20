export default function advertisingDetailDialog(config) {
    return {
        endpoint: config.endpoint,
        labels: config.labels ?? {},
        loading: false,
        error: "",
        campaign: null,
        controller: null,
        lastId: null,

        async load(id) {
            this.lastId = id;
            this.controller?.abort();

            const controller = new AbortController();
            this.controller = controller;
            this.loading = true;
            this.error = "";
            this.campaign = null;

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

                this.campaign = payload.data ?? null;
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
            if (this.lastId) {
                this.load(this.lastId);
            }
        },
    };
}
