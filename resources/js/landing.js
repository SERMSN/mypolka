export default function initLanding() {
    const landing = document.querySelector(".landing-index");

    if (! landing) {
        return;
    }

    const root = document.documentElement;
    const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    const accentNames = ["brand", "green", "blue", "purple", "red"];

    const store = {
        get(key) {
            try {
                return window.localStorage.getItem(key);
            } catch (error) {
                return null;
            }
        },
        set(key, value) {
            try {
                window.localStorage.setItem(key, value);
            } catch (error) {
                // Storage may be unavailable in private or restricted contexts.
            }
        },
    };

    /* ------------------------------------------------------------------
     * Accent picker
     * ------------------------------------------------------------------ */

    const accentPicker = landing.querySelector("[data-accent-picker]");
    const accentToggle = landing.querySelector("[data-accent-toggle]");
    const accentMenu = landing.querySelector("[data-accent-menu]");
    const accentOptions = Array.from(landing.querySelectorAll("[data-accent-option]"));

    function applyAccent(accent, persist = true) {
        if (! accentNames.includes(accent)) {
            accent = "brand";
        }

        root.dataset.accent = accent;

        if (persist) {
            store.set("mypolka-accent", accent);
        }

        let current = null;

        accentOptions.forEach((option) => {
            const active = option.dataset.accentOption === accent;

            option.classList.toggle("is-active", active);
            option.setAttribute("aria-checked", active ? "true" : "false");
            option.tabIndex = active ? 0 : -1;

            if (active) {
                current = option;
            }
        });

        if (accentToggle && current) {
            const label = `${accentToggle.dataset.accentPrefix || ""}: ${current.dataset.accentLabel || ""}`.trim();

            accentToggle.setAttribute("aria-label", label);
            accentToggle.setAttribute("title", label);
        }
    }

    function openAccentMenu() {
        if (! accentMenu || ! accentToggle) {
            return;
        }

        accentMenu.hidden = false;
        accentMenu.setAttribute("aria-hidden", "false");
        accentToggle.setAttribute("aria-expanded", "true");

        const active = accentMenu.querySelector(".accent-option.is-active");

        window.requestAnimationFrame(() => active?.focus());
    }

    function closeAccentMenu(focusToggle = false) {
        if (! accentMenu || ! accentToggle) {
            return;
        }

        accentMenu.hidden = true;
        accentMenu.setAttribute("aria-hidden", "true");
        accentToggle.setAttribute("aria-expanded", "false");

        if (focusToggle) {
            accentToggle.focus();
        }
    }

    function initAccentPicker() {
        if (! accentPicker || ! accentToggle || ! accentMenu) {
            return;
        }

        applyAccent(root.dataset.accent || "brand", false);

        accentToggle.addEventListener("click", () => {
            if (accentMenu.hidden) {
                openAccentMenu();
            } else {
                closeAccentMenu();
            }
        });

        accentOptions.forEach((option) => {
            option.addEventListener("click", () => {
                applyAccent(option.dataset.accentOption || "brand");
                closeAccentMenu(true);
            });
        });

        accentMenu.addEventListener("keydown", (event) => {
            const items = accentOptions;
            const index = items.indexOf(document.activeElement);

            if (event.key === "Escape") {
                event.stopPropagation();
                closeAccentMenu(true);

                return;
            }

            if (! ["ArrowDown", "ArrowUp", "Home", "End"].includes(event.key)) {
                return;
            }

            event.preventDefault();

            let next = index;

            if (event.key === "ArrowDown") {
                next = (index + 1) % items.length;
            } else if (event.key === "ArrowUp") {
                next = (index - 1 + items.length) % items.length;
            } else if (event.key === "Home") {
                next = 0;
            } else if (event.key === "End") {
                next = items.length - 1;
            }

            items[next]?.focus();
        });

        document.addEventListener("click", (event) => {
            if (! accentMenu.hidden && ! accentPicker.contains(event.target)) {
                closeAccentMenu();
            }
        });

        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && ! accentMenu.hidden) {
                closeAccentMenu(true);
            }
        });
    }

    /* ------------------------------------------------------------------
     * Reveal and counters
     * ------------------------------------------------------------------ */

    function formatNumber(value, decimals, locale, format) {
        if (format === "currency") {
            return new Intl.NumberFormat(locale, {
                style: "currency",
                currency: "RUB",
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            }).format(value);
        }

        return new Intl.NumberFormat(locale, {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        }).format(value);
    }

    function animateCounter(element) {
        if (element.dataset.countDone === "true") {
            return;
        }

        const target = Number.parseFloat(element.dataset.count || "0");
        const decimals = Number.parseInt(element.dataset.decimals || "0", 10);
        const duration = Number.parseInt(element.dataset.countDuration || "1300", 10);
        const prefix = element.dataset.prefix || "";
        const suffix = element.dataset.suffix || "";
        const locale = root.lang || "en";
        const format = element.dataset.format || "";

        if (! Number.isFinite(target)) {
            return;
        }

        if (reduceMotion) {
            element.textContent = `${prefix}${formatNumber(target, decimals, locale, format)}${suffix}`;
            element.dataset.countDone = "true";

            return;
        }

        const finish = () => {
            if (element.dataset.countDone === "true") {
                return;
            }

            element.textContent = `${prefix}${formatNumber(target, decimals, locale, format)}${suffix}`;
            element.dataset.countDone = "true";
        };

        const fallback = window.setTimeout(finish, duration + 180);
        const start = performance.now();

        function frame(now) {
            if (element.dataset.countDone === "true") {
                window.clearTimeout(fallback);

                return;
            }

            const progress = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);

            element.textContent = `${prefix}${formatNumber(target * eased, decimals, locale, format)}${suffix}`;

            if (progress < 1) {
                window.requestAnimationFrame(frame);

                return;
            }

            window.clearTimeout(fallback);
            finish();
        }

        window.requestAnimationFrame(frame);
    }

    function initReveal() {
        const elements = Array.from(landing.querySelectorAll("[data-reveal]"));

        if (reduceMotion || ! ("IntersectionObserver" in window)) {
            elements.forEach((element) => element.classList.add("is-visible"));

            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (! entry.isIntersecting) {
                    return;
                }

                entry.target.classList.add("is-visible");
                observer.unobserve(entry.target);
            });
        }, {
            threshold: 0.14,
            rootMargin: "0px 0px -6% 0px",
        });

        elements.forEach((element) => observer.observe(element));
    }

    function initCounters() {
        const counters = Array.from(landing.querySelectorAll("[data-count]"));

        if (reduceMotion || ! ("IntersectionObserver" in window)) {
            counters.forEach(animateCounter);

            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (! entry.isIntersecting) {
                    return;
                }

                animateCounter(entry.target);
                observer.unobserve(entry.target);
            });
        }, { threshold: 0.45 });

        counters.forEach((counter) => observer.observe(counter));
    }

    /* ------------------------------------------------------------------
     * Chapter rail
     * ------------------------------------------------------------------ */

    function initChapterRail() {
        const links = Array.from(landing.querySelectorAll("[data-chapter-link]"));

        if (! links.length) {
            return;
        }

        const chapters = links
            .map((link) => landing.querySelector(link.getAttribute("href")))
            .filter(Boolean);

        function setActive(id) {
            links.forEach((link) => {
                const active = link.getAttribute("href") === `#${id}`;

                link.classList.toggle("is-active", active);

                if (active) {
                    link.setAttribute("aria-current", "true");
                } else {
                    link.removeAttribute("aria-current");
                }
            });
        }

        function update() {
            const readingLine = window.innerHeight * 0.38;
            let active = chapters[0];

            chapters.forEach((chapter) => {
                if (chapter.getBoundingClientRect().top <= readingLine) {
                    active = chapter;
                }
            });

            setActive(active?.id);
        }

        let scheduled = false;

        window.addEventListener("scroll", () => {
            if (scheduled) {
                return;
            }

            scheduled = true;
            window.requestAnimationFrame(() => {
                scheduled = false;
                update();
            });
        }, { passive: true });

        window.addEventListener("resize", update);
        update();
    }

    /* ------------------------------------------------------------------
     * Page chrome
     * ------------------------------------------------------------------ */

    function initScrollChrome() {
        const progress = landing.querySelector("[data-scroll-progress]");
        const header = landing.querySelector(".topbar");

        let scheduled = false;

        function update() {
            scheduled = false;

            if (progress) {
                const max = document.documentElement.scrollHeight - window.innerHeight;
                const ratio = max > 0 ? Math.min(1, Math.max(0, window.scrollY / max)) : 0;

                progress.style.transform = `scaleX(${ratio.toFixed(4)})`;
            }

            if (header) {
                header.classList.toggle("is-scrolled", window.scrollY > 10);
            }
        }

        window.addEventListener("scroll", () => {
            if (scheduled) {
                return;
            }

            scheduled = true;
            window.requestAnimationFrame(update);
        }, { passive: true });

        update();
    }

    initAccentPicker();
    initReveal();
    initCounters();
    initChapterRail();
    initScrollChrome();
}
