export default function reviewReplyDialog(config) {
    return {
        endpoint: config.endpoint,
        labels: config.labels ?? {},
        review: null,
        answer: "",
        saving: false,
        error: "",

        prepare(review) {
            this.review = review;
            this.answer = review?.answer ?? "";
            this.error = "";
            this.saving = false;
        },

        async submit() {
            if (this.saving || !this.review) {
                return;
            }

            this.saving = true;
            this.error = "";
            const query = this.$store.cabinetFilter.queryString();
            const url = this.endpoint.replace("__ID__", encodeURIComponent(this.review.id))
                + (query ? `?${query}` : "");

            try {
                const response = await fetch(url, {
                    method: "POST",
                    credentials: "same-origin",
                    headers: {
                        Accept: "application/json",
                        "Content-Type": "application/json",
                        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content ?? "",
                        "X-Requested-With": "XMLHttpRequest",
                    },
                    body: JSON.stringify({ answer: this.answer }),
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

                window.dispatchEvent(new CustomEvent('review-saved'));
                window.dispatchEvent(new CustomEvent('cabinet-data-changed'));
            } catch {
                this.error = this.labels.saveError;
            } finally {
                this.saving = false;
            }
        },
    };
}
