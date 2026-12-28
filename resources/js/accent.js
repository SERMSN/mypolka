const ACCENTS = ["brand", "green", "blue", "purple", "red"];
const STORAGE_KEY = "mypolka-accent";
const root = document.documentElement;

function readStoredAccent() {
    try {
        return window.localStorage.getItem(STORAGE_KEY);
    } catch (error) {
        return null;
    }
}

function storeAccent(accent) {
    try {
        window.localStorage.setItem(STORAGE_KEY, accent);
    } catch (error) {
        // Storage may be unavailable in private or restricted contexts.
    }
}

function normalizeAccent(accent) {
    return ACCENTS.includes(accent) ? accent : "brand";
}

/**
 * Applies the accent to the document and keeps every picker in sync.
 */
function applyAccent(accent, persist = true) {
    accent = normalizeAccent(accent);
    root.dataset.accent = accent;

    if (persist) {
        storeAccent(accent);
    }

    const currentLabel = document.querySelector(`[data-accent-option="${accent}"]`)?.dataset.accentLabel || "";

    document.querySelectorAll("[data-accent-option]").forEach((option) => {
        const active = option.dataset.accentOption === accent;

        option.classList.toggle("is-active", active);
        option.setAttribute("aria-checked", active ? "true" : "false");
        option.tabIndex = active ? 0 : -1;
    });

    document.querySelectorAll("[data-accent-toggle]").forEach((toggle) => {
        const label = `${toggle.dataset.accentPrefix || ""}: ${currentLabel}`.trim();

        toggle.setAttribute("aria-label", label);
        toggle.setAttribute("title", label);
    });

    if (persist) {
        window.dispatchEvent(new CustomEvent("accent-changed", { detail: accent }));
    }
}

export default function initAccentPickers() {
    const pickers = Array.from(document.querySelectorAll("[data-accent-picker]"));

    if (! pickers.length) {
        return;
    }

    applyAccent(normalizeAccent(root.dataset.accent || readStoredAccent()), false);

    const entries = [];

    function closeAll(focusToggle = false) {
        entries.forEach((entry) => entry.close(focusToggle));
    }

    pickers.forEach((picker) => {
        const toggle = picker.querySelector("[data-accent-toggle]");
        const menu = picker.querySelector("[data-accent-menu]");
        const options = Array.from(picker.querySelectorAll("[data-accent-option]"));

        if (! toggle || ! menu || ! options.length) {
            return;
        }

        const entry = {
            picker,
            toggle,
            menu,
            options,
            open() {
                closeAll();
                menu.hidden = false;
                menu.setAttribute("aria-hidden", "false");
                toggle.setAttribute("aria-expanded", "true");

                const active = menu.querySelector(".is-active") || options[0];

                window.requestAnimationFrame(() => active?.focus());
            },
            close(focusToggle = false) {
                menu.hidden = true;
                menu.setAttribute("aria-hidden", "true");
                toggle.setAttribute("aria-expanded", "false");

                if (focusToggle) {
                    toggle.focus();
                }
            },
        };

        entries.push(entry);

        toggle.addEventListener("click", () => {
            if (menu.hidden) {
                entry.open();
            } else {
                entry.close();
            }
        });

        options.forEach((option) => {
            option.addEventListener("click", () => {
                applyAccent(option.dataset.accentOption || "brand");
                entry.close(true);
            });
        });

        menu.addEventListener("keydown", (event) => {
            const index = options.indexOf(document.activeElement);

            if (event.key === "Escape") {
                event.stopPropagation();
                entry.close(true);

                return;
            }

            if (! ["ArrowDown", "ArrowUp", "Home", "End"].includes(event.key)) {
                return;
            }

            event.preventDefault();

            let next = index;

            if (event.key === "Home") {
                next = 0;
            } else if (event.key === "End") {
                next = options.length - 1;
            } else if (event.key === "ArrowDown") {
                next = index < 0 ? 0 : (index + 1) % options.length;
            } else if (event.key === "ArrowUp") {
                next = index < 0 ? options.length - 1 : (index - 1 + options.length) % options.length;
            }

            options[next]?.focus();
        });
    });

    document.addEventListener("click", (event) => {
        entries.forEach((entry) => {
            if (! entry.menu.hidden && ! entry.picker.contains(event.target)) {
                entry.close();
            }
        });
    });

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") {
            closeAll();
        }
    });
}
