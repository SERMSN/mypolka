/**
 * Async cabinet table shared by Products, Stocks and Finance.
 *
 * Global filters (period, marketplace) come from the cabinetFilter store.
 * Local filters, search, sorting, pagination and per-page size live here.
 */
export default function cabinetTable(config) {
    const filterKeys = config.filterKeys ?? [];
    const filters = {};

    filterKeys.forEach((key) => {
        filters[key] = "";
    });

    return {
        endpoint: config.endpoint,
        allowedSorts: config.allowedSorts ?? [],
        filterKeys,
        allowedFilters: config.allowedFilters ?? {},
        perPageOptions: config.perPageOptions ?? [10, 30, 50, 100, 500],
        defaultPerPage: config.defaultPerPage ?? 10,
        defaultSort: config.defaultSort ?? (config.allowedSorts?.[0] ?? ""),
        defaultDir: config.defaultDir ?? "asc",
        classes: config.classes ?? {},
        labels: config.labels ?? {},

        sort: config.defaultSort ?? (config.allowedSorts?.[0] ?? ""),
        dir: config.defaultDir ?? "asc",
        page: 1,
        perPage: config.defaultPerPage ?? 10,
        search: "",
        filters,

        rows: [],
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
            allowed_count: 0,
            locked_count: 0,
            total_products: 0,
        },

        loading: true,
        error: "",
        controller: null,

        boot() {
            this.readUrl();
            this.fetchItems("replace");
        },

        readUrl() {
            const params = new URLSearchParams(window.location.search);
            const sort = params.get("sort") || this.defaultSort;
            const rawDir = params.get("dir");
            const page = Number.parseInt(params.get("page") || "1", 10);
            const perPage = Number.parseInt(params.get("per_page") || String(this.defaultPerPage), 10);

            this.sort = this.allowedSorts.includes(sort) ? sort : this.defaultSort;
            this.dir = rawDir === "desc" ? "desc" : (rawDir === "asc" ? "asc" : this.defaultDir);
            this.page = Number.isFinite(page) && page > 0 ? page : 1;
            this.perPage = this.perPageOptions.includes(perPage) ? perPage : this.defaultPerPage;
            this.search = params.get("search") || "";

            this.filterKeys.forEach((key) => {
                const value = params.get(key) || "";
                const allowed = this.allowedFilters[key];

                this.filters[key] = !allowed || allowed.includes(value) ? value : "";
            });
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

            this.filterKeys.forEach((key) => {
                if (this.filters[key]) {
                    params.set(key, this.filters[key]);
                }
            });

            return this.$store.cabinetFilter.applyTo(params);
        },

        targetUrl() {
            const query = this.queryParams().toString();

            return window.location.pathname + (query ? `?${query}` : "") + window.location.hash;
        },

        async fetchItems(historyMode = "push") {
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

                if (this.controller !== controller) {
                    return;
                }

                this.rows = payload.data ?? [];
                this.meta = payload.meta ?? this.meta;
                this.sort = payload.state?.sort ?? this.sort;
                this.dir = payload.state?.dir ?? this.dir;
                this.page = payload.state?.page ?? this.page;
                this.perPage = payload.state?.per_page ?? this.perPage;
                this.search = payload.state?.search ?? this.search;
                this.filterKeys.forEach((key) => {
                    this.filters[key] = payload.state?.filters?.[key] ?? "";
                });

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

        setSearch(value) {
            const search = String(value ?? "").trim();

            if (search === this.search) {
                return;
            }

            this.search = search;
            this.page = 1;
            this.fetchItems("push");
        },

        setFilter(key, value) {
            if (!this.filterKeys.includes(key)) {
                return;
            }

            if ((this.filters[key] || "") === (value || "")) {
                return;
            }

            this.filters[key] = value || "";
            this.page = 1;
            this.fetchItems("push");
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
            this.fetchItems("push");
        },

        setPerPage(value) {
            const perPage = Number.parseInt(value, 10);

            if (!this.perPageOptions.includes(perPage)) {
                return;
            }

            this.perPage = perPage;
            this.page = 1;
            this.fetchItems("push");
        },

        hasActiveFilters() {
            return Boolean(this.search) || this.filterKeys.some((key) => Boolean(this.filters[key]));
        },

        resetFilters() {
            this.search = "";
            this.filterKeys.forEach((key) => {
                this.filters[key] = "";
            });
            this.page = 1;
            this.fetchItems("push");
        },

        onCabinetFilterChanged() {
            this.page = 1;
            this.fetchItems("replace");
        },

        goToPage(page) {
            if (typeof page !== "number" || page === this.page) {
                return;
            }

            this.page = page;
            this.fetchItems("push");
        },

        retry() {
            this.fetchItems("replace");
        },
    };
}
