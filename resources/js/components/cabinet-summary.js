/**
 * Async shell for cabinet summaries that render custom content after the cards.
 */
export default function cabinetSummary(config) {
    return {
        endpoint: config.endpoint,
        labels: config.labels ?? {},
        loading: true,
        error: "",
        controller: null,
        cards: [],
        data: {},

        boot() {
            this.fetchSummary();
        },

        async fetchSummary() {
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

                this.data = payload.data ?? {};
                this.cards = this.data.cards ?? [];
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
            this.fetchSummary();
        },

        refresh() {
            this.fetchSummary();
        },

        retry() {
            this.fetchSummary();
        },
    };
}
