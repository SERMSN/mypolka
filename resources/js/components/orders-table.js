/**
 * Async Orders table.
 *
 * Configuration (endpoint, allowed values, labels, classes) is rendered by Blade
 * into x-data, so this module contains no user-facing strings.
 */
export default function ordersTable(config) {
    return {
        endpoint: config.endpoint,
        allowedSorts: config.allowedSorts ?? [],
        statuses: config.statuses ?? [],
        perPageOptions: config.perPageOptions ?? [10, 30, 50, 100, 500],
        defaultPerPage: config.defaultPerPage ?? 10,
        classes: config.classes ?? {},
        labels: config.labels ?? {},

        sort: "date",
        dir: "desc",
        page: 1,
        perPage: config.defaultPerPage ?? 10,
        search: "",
        status: "",

        orders: [],
        meta: {
            current_page: 1,
            last_page: 1,
            per_page: config.defaultPerPage ?? 10,
            total: 0,
            from: null,
            to: null,
            summary: "",
            pages: [],
            has_previous: false,
            has_next: false,
        },

        loading: true,
        error: "",
        controller: null,

        boot() {
            this.readUrl();
            this.fetchOrders("replace");
        },

        readUrl() {
            const params = new URLSearchParams(window.location.search);
            const sort = params.get("sort") || "date";
            const page = Number.parseInt(params.get("page") || "1", 10);
            const perPage = Number.parseInt(params.get("per_page") || String(this.defaultPerPage), 10);
            const search = params.get("search") || "";
            const status = params.get("status") || "";

            this.sort = this.allowedSorts.includes(sort) ? sort : "date";
            this.dir = params.get("dir") === "asc" ? "asc" : "desc";
            this.page = Number.isFinite(page) && page > 0 ? page : 1;
            this.perPage = this.perPageOptions.includes(perPage) ? perPage : this.defaultPerPage;
            this.search = search;
            this.status = this.statuses.includes(status) ? status : "";
        },

        queryParams() {
            const params = new URLSearchParams();
            params.set("sort", this.sort);
            params.set("dir", this.dir);
            params.set("page", String(this.page));
            params.set("per_page", String(this.perPage));

            if (this.search) {
                params.set("search", this.search);
            }

            if (this.status) {
                params.set("status", this.status);
            }

            return this.$store.cabinetFilter.applyTo(params);
        },

        targetUrl() {
            return `${window.location.pathname}?${this.queryParams().toString()}`;
        },

        async fetchOrders(historyMode = "push") {
            this.controller?.abort();

            const controller = new AbortController();
            this.controller = controller;
            this.loading = true;
            this.error = "";

            try {
                const response = await fetch(`${this.endpoint}?${this.queryParams().toString()}`, {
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

                this.orders = payload.data ?? [];
                this.meta = payload.meta ?? this.meta;
                this.sort = payload.state?.sort ?? this.sort;
                this.dir = payload.state?.dir ?? this.dir;
                this.page = payload.state?.page ?? this.page;
                this.perPage = payload.state?.per_page ?? this.perPage;
                this.search = payload.state?.search ?? this.search;
                this.status = payload.state?.status ?? "";

                if (historyMode === "push") {
                    window.history.pushState({}, "", this.targetUrl());
                } else if (historyMode === "replace") {
                    window.history.replaceState({}, "", this.targetUrl());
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

        setSort(column) {
            if (!this.allowedSorts.includes(column)) {
                return;
            }

            if (this.sort === column) {
                this.dir = this.dir === "asc" ? "desc" : "asc";
            } else {
                this.sort = column;
                this.dir = "asc";
            }

            this.page = 1;
            this.fetchOrders("push");
        },

        setSearch(value) {
            const search = String(value ?? "").trim();

            if (search === this.search) {
                return;
            }

            this.search = search;
            this.page = 1;
            this.fetchOrders("push");
        },

        setFilter(key, value) {
            if (key === "status") {
                this.status = value;
            } else {
                return;
            }

            this.page = 1;
            this.fetchOrders("push");
        },

        setPerPage(value) {
            const perPage = Number.parseInt(value, 10);

            if (!this.perPageOptions.includes(perPage)) {
                return;
            }

            this.perPage = perPage;
            this.page = 1;
            this.fetchOrders("push");
        },

        resetFilters() {
            this.search = "";
            this.status = "";
            this.page = 1;
            this.fetchOrders("push");
        },

        hasActiveFilters() {
            return Boolean(this.search) || Boolean(this.status);
        },

        onCabinetFilterChanged() {
            this.page = 1;
            this.fetchOrders("replace");
        },

        goToPage(page) {
            if (typeof page !== "number" || page === this.page) {
                return;
            }

            this.page = page;
            this.fetchOrders("push");
        },

        retry() {
            this.fetchOrders("replace");
        },
    };
}
