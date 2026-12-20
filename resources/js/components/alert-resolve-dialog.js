export default function alertResolveDialog(config) {
    return {
        endpoint: config.endpoint,
        labels: config.labels ?? {},
        alert: null,
        saving: false,
        error: "",

        prepare(alert) {
            this.alert = alert;
            this.error = "";
            this.saving = false;
        },

        async submit() {
            if (this.saving || !this.alert) {
                return;
            }

            this.saving = true;
            this.error = "";
            const query = this.$store.cabinetFilter.queryString();
            const url = this.endpoint.replace("__ID__", encodeURIComponent(this.alert.id))
                + (query ? `?${query}` : "");

            try {
                const response = await fetch(url, {
                    method: "POST",
                    credentials: "same-origin",
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content ?? "",
                        "X-Requested-With": "XMLHttpRequest",
                    },
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    this.error = response.status === 401
                        ? (this.labels.sessionExpired || this.labels.saveError)
                        : (payload?.message || this.labels.saveError);

                    return;
                }

                if (payload?.counters) {
                    this.$store.cabinetCounters?.set(payload.counters);
                }

                window.dispatchEvent(new CustomEvent('alert-resolved'));
                window.dispatchEvent(new CustomEvent('cabinet-data-changed'));
            } catch {
                this.error = this.labels.saveError;
            } finally {
                this.saving = false;
            }
        },
    };
}
