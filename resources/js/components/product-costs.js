export default function productCosts(config) {
    return {
        endpoint: config.endpoint,
        csrf: config.csrf,
        labels: config.labels || {},
        activeKey: null,
        activeSku: null,
        draft: '',
        saving: false,
        error: '',
        saved: false,
        savedMessage: '',

        init() {
            this.begin = this.begin.bind(this);
            this.cancel = this.cancel.bind(this);
            this.accept = this.accept.bind(this);
        },

        begin(key, sku, value) {
            if (this.saving) {
                return;
            }

            this.activeKey = key;
            this.activeSku = sku;
            this.draft = value ?? '';
            this.error = '';
            this.saved = false;

            this.$nextTick(() => {
                const input = this.$el.querySelector("[data-cost-input]");

                if (input) {
                    input.focus();
                    input.select();
                }
            });
        },

        cancel() {
            if (this.saving) {
                return;
            }

            this.activeKey = null;
            this.activeSku = null;
            this.draft = '';
            this.error = '';
        },

        async accept() {
            if (this.saving || this.activeSku === null) {
                return;
            }

            const cost = this.normalizeCost(this.draft);

            if (! /^(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/.test(cost)) {
                this.error = this.labels.invalidCost || this.labels.saveError || '';

                return;
            }

            this.saving = true;
            this.error = '';
            this.saved = false;

            try {
                const response = await fetch(this.endpoint, {
                    method: "PATCH",
                    headers: {
                        Accept: "application/json",
                        "Content-Type": "application/json",
                        "X-CSRF-TOKEN": this.csrf,
                    },
                    body: JSON.stringify({
                        sku: this.activeSku,
                        cost,
                    }),
                });
                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    this.error = payload.message || this.labels.saveError || '';

                    return;
                }

                this.activeKey = null;
                this.activeSku = null;
                this.draft = '';
                this.saved = true;
                this.savedMessage = this.labels.saved || '';
                window.dispatchEvent(new CustomEvent("cabinet-data-changed"));
                window.setTimeout(() => {
                    this.saved = false;
                }, 2200);
            } catch {
                this.error = this.labels.saveError || '';
            } finally {
                this.saving = false;
            }
        },

        normalizeCost(value) {
            let normalized = String(value ?? '')
                .trim()
                .replace(/\u00A0/g, ' ')
                .replace(/\s+/g, '')
                .replace(/₽/g, '')
                .replace(/руб\.?/giu, '');

            if (normalized === '') {
                return '';
            }

            const comma = normalized.lastIndexOf(',');
            const dot = normalized.lastIndexOf('.');

            if (comma !== -1 && dot !== -1) {
                if (comma > dot) {
                    normalized = normalized.replace(/\./g, '').replace(',', '.');
                } else {
                    normalized = normalized.replace(/,/g, '');
                }
            } else if (comma !== -1) {
                normalized = normalized.replace(',', '.');
            }

            return normalized;
        },
    };
}
