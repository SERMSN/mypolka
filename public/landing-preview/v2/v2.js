(() => {
    const root = document.documentElement;
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const accentNames = ['brand', 'green', 'blue', 'purple', 'red'];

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

    const themeToggles = Array.from(document.querySelectorAll('[data-theme-toggle]'));
    const themeColors = { light: '#f7f8fa', dark: '#0c0f13' };

    function applyTheme(theme, persist = true) {
        theme = theme === 'dark' ? 'dark' : 'light';
        root.dataset.theme = theme;

        if (document.body) {
            document.body.dataset.theme = theme;
            document.body.style.colorScheme = theme;
        }

        root.style.colorScheme = theme;

        if (persist) {
            store.set('theme', theme);
        }

        themeToggles.forEach((toggle) => {
            toggle.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
            toggle.setAttribute('aria-label', theme === 'dark' ? 'Включить светлую тему' : 'Включить тёмную тему');
        });

        document.querySelectorAll('meta[name="theme-color"]').forEach((meta) => {
            meta.setAttribute('content', themeColors[theme] || themeColors.light);
        });
    }

    function initTheme() {
        const initial = root.dataset.theme === 'dark' ? 'dark' : 'light';
        applyTheme(initial, false);

        themeToggles.forEach((toggle) => {
            toggle.addEventListener('click', () => {
                applyTheme(root.dataset.theme === 'dark' ? 'light' : 'dark');
            });
        });
    }

    /* ------------------------------------------------------------------
     * Accent picker
     * ------------------------------------------------------------------ */

    const accentPicker = document.querySelector('[data-accent-picker]');
    const accentToggle = document.querySelector('[data-accent-toggle]');
    const accentMenu = document.querySelector('[data-accent-menu]');
    const accentOptions = Array.from(document.querySelectorAll('[data-accent-option]'));

    function applyAccent(accent, persist = true) {
        if (! accentNames.includes(accent)) {
            accent = 'brand';
        }

        root.dataset.accent = accent;

        if (document.body) {
            document.body.dataset.accent = accent;
        }

        if (persist) {
            store.set('mypolka-accent', accent);
        }

        let current = null;

        accentOptions.forEach((option) => {
            const active = option.dataset.accentOption === accent;

            option.classList.toggle('is-active', active);
            option.setAttribute('aria-checked', active ? 'true' : 'false');
            option.tabIndex = active ? 0 : -1;

            if (active) {
                current = option;
            }
        });

        if (accentToggle && current) {
            const label = `${accentToggle.dataset.accentPrefix || 'Цвет интерфейса'}: ${current.dataset.accentLabel || ''}`;

            accentToggle.setAttribute('aria-label', label);
            accentToggle.setAttribute('title', label);
        }
    }

    function openAccentMenu() {
        if (! accentMenu || ! accentToggle) {
            return;
        }

        accentMenu.hidden = false;
        accentMenu.setAttribute('aria-hidden', 'false');
        accentToggle.setAttribute('aria-expanded', 'true');

        const active = accentMenu.querySelector('.accent-option.is-active');

        window.requestAnimationFrame(() => active?.focus());
    }

    function closeAccentMenu(focusToggle = false) {
        if (! accentMenu || ! accentToggle) {
            return;
        }

        accentMenu.hidden = true;
        accentMenu.setAttribute('aria-hidden', 'true');
        accentToggle.setAttribute('aria-expanded', 'false');

        if (focusToggle) {
            accentToggle.focus();
        }
    }

    function initAccentPicker() {
        if (! accentPicker || ! accentToggle || ! accentMenu) {
            return;
        }

        applyAccent(root.dataset.accent || 'brand', false);

        accentToggle.addEventListener('click', () => {
            if (accentMenu.hidden) {
                openAccentMenu();
            } else {
                closeAccentMenu();
            }
        });

        accentOptions.forEach((option) => {
            option.addEventListener('click', () => {
                applyAccent(option.dataset.accentOption || 'brand');
                closeAccentMenu(true);
            });
        });

        accentMenu.addEventListener('keydown', (event) => {
            const items = accentOptions;
            const index = items.indexOf(document.activeElement);

            if (event.key === 'Escape') {
                event.stopPropagation();
                closeAccentMenu(true);

                return;
            }

            if (! ['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
                return;
            }

            event.preventDefault();

            let next = index;

            if (event.key === 'ArrowDown') {
                next = (index + 1) % items.length;
            } else if (event.key === 'ArrowUp') {
                next = (index - 1 + items.length) % items.length;
            } else if (event.key === 'Home') {
                next = 0;
            } else if (event.key === 'End') {
                next = items.length - 1;
            }

            items[next]?.focus();
        });

        document.addEventListener('click', (event) => {
            if (! accentMenu.hidden && ! accentPicker.contains(event.target)) {
                closeAccentMenu();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && ! accentMenu.hidden) {
                closeAccentMenu(true);
            }
        });
    }

    /* ------------------------------------------------------------------
     * Mobile navigation
     * ------------------------------------------------------------------ */

    function initMobileNavigation() {
        document.querySelectorAll('[data-menu-toggle]').forEach((button) => {
            const panel = document.querySelector('[data-mobile-nav]');

            if (! panel) {
                return;
            }

            button.addEventListener('click', () => {
                const open = panel.dataset.open === 'true';

                panel.dataset.open = open ? 'false' : 'true';
                button.setAttribute('aria-expanded', open ? 'false' : 'true');
            });
        });

        document.querySelectorAll('[data-mobile-nav] a').forEach((link) => {
            link.addEventListener('click', () => {
                const panel = link.closest('[data-mobile-nav]');
                const toggle = document.querySelector('[data-menu-toggle]');

                if (panel) {
                    panel.dataset.open = 'false';
                }

                if (toggle) {
                    toggle.setAttribute('aria-expanded', 'false');
                }
            });
        });
    }

    /* ------------------------------------------------------------------
     * Reveal, counters and small charts
     * ------------------------------------------------------------------ */

    function formatNumber(value, decimals) {
        return new Intl.NumberFormat('ru-RU', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        }).format(value);
    }

    function animateCounter(element) {
        if (element.dataset.countDone === 'true') {
            return;
        }

        const target = Number.parseFloat(element.dataset.count || '0');
        const decimals = Number.parseInt(element.dataset.decimals || '0', 10);
        const duration = Number.parseInt(element.dataset.countDuration || '1300', 10);
        const prefix = element.dataset.prefix || '';
        const suffix = element.dataset.suffix || '';

        if (! Number.isFinite(target)) {
            return;
        }

        if (reduceMotion) {
            element.textContent = `${prefix}${formatNumber(target, decimals)}${suffix}`;
            element.dataset.countDone = 'true';

            return;
        }

        const finish = () => {
            if (element.dataset.countDone === 'true') {
                return;
            }

            element.textContent = `${prefix}${formatNumber(target, decimals)}${suffix}`;
            element.dataset.countDone = 'true';
        };

        const fallback = window.setTimeout(finish, duration + 180);
        const start = performance.now();

        function frame(now) {
            if (element.dataset.countDone === 'true') {
                window.clearTimeout(fallback);

                return;
            }

            const progress = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);

            element.textContent = `${prefix}${formatNumber(target * eased, decimals)}${suffix}`;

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
        const elements = Array.from(document.querySelectorAll('[data-reveal]'));

        if (reduceMotion || ! ('IntersectionObserver' in window)) {
            elements.forEach((element) => element.classList.add('is-visible'));

            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (! entry.isIntersecting) {
                    return;
                }

                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            });
        }, {
            threshold: 0.14,
            rootMargin: '0px 0px -6% 0px',
        });

        elements.forEach((element) => observer.observe(element));
    }

    function initCounters() {
        const counters = Array.from(document.querySelectorAll('[data-count]'));

        if (reduceMotion || ! ('IntersectionObserver' in window)) {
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
     * Tabs / feature explorer
     * ------------------------------------------------------------------ */

    function initTabs() {
        document.querySelectorAll('[data-tabs]').forEach((group) => {
            const tabs = Array.from(group.querySelectorAll('[data-tab]'));
            const panels = Array.from(group.querySelectorAll('[data-tab-panel]'));

            if (! tabs.length || ! panels.length) {
                return;
            }

            function activate(name) {
                tabs.forEach((tab) => {
                    const active = tab.dataset.tab === name;

                    tab.classList.toggle('is-active', active);
                    tab.setAttribute('aria-selected', active ? 'true' : 'false');
                    tab.tabIndex = active ? 0 : -1;
                });

                panels.forEach((panel) => {
                    const active = panel.dataset.tabPanel === name;

                    panel.hidden = ! active;
                    panel.classList.remove('is-visible');

                    if (active) {
                        window.requestAnimationFrame(() => {
                            panel.classList.add('is-visible');
                        });
                    }
                });
            }

            tabs.forEach((tab) => {
                tab.addEventListener('click', () => activate(tab.dataset.tab));
                tab.addEventListener('keydown', (event) => {
                    if (! ['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
                        return;
                    }

                    event.preventDefault();

                    const current = tabs.indexOf(tab);
                    let next = current;

                    if (event.key === 'ArrowRight') {
                        next = (current + 1) % tabs.length;
                    } else if (event.key === 'ArrowLeft') {
                        next = (current - 1 + tabs.length) % tabs.length;
                    } else if (event.key === 'Home') {
                        next = 0;
                    } else if (event.key === 'End') {
                        next = tabs.length - 1;
                    }

                    const target = tabs[next];

                    target.focus();
                    activate(target.dataset.tab);
                });
            });

            const initial = tabs.find((tab) => tab.getAttribute('aria-selected') === 'true') || tabs[0];
            activate(initial.dataset.tab);
        });
    }

    /* ------------------------------------------------------------------
     * Chapter rail (Index variant)
     * ------------------------------------------------------------------ */

    function initChapterRail() {
        const links = Array.from(document.querySelectorAll('[data-chapter-link]'));

        if (! links.length || ! ('IntersectionObserver' in window)) {
            return;
        }

        const chapters = links
            .map((link) => document.querySelector(link.getAttribute('href')))
            .filter(Boolean);

        function setActive(id) {
            links.forEach((link) => {
                const active = link.getAttribute('href') === `#${id}`;

                link.classList.toggle('is-active', active);

                if (active) {
                    link.setAttribute('aria-current', 'true');
                } else {
                    link.removeAttribute('aria-current');
                }
            });
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    setActive(entry.target.id);
                }
            });
        }, {
            threshold: 0,
            rootMargin: '-30% 0px -56% 0px',
        });

        chapters.forEach((chapter) => observer.observe(chapter));
        setActive(chapters[0]?.id);
    }

    /* ------------------------------------------------------------------
     * Frame / page chrome
     * ------------------------------------------------------------------ */

    function initScrollChrome() {
        const progress = document.querySelector('[data-scroll-progress]');
        const header = document.querySelector('.topbar');

        let scheduled = false;

        function update() {
            scheduled = false;

            if (progress) {
                const max = document.documentElement.scrollHeight - window.innerHeight;
                const ratio = max > 0 ? Math.min(1, Math.max(0, window.scrollY / max)) : 0;

                progress.style.transform = `scaleX(${ratio.toFixed(4)})`;
            }

            if (header) {
                header.classList.toggle('is-scrolled', window.scrollY > 10);
            }
        }

        window.addEventListener('scroll', () => {
            if (scheduled) {
                return;
            }

            scheduled = true;
            window.requestAnimationFrame(update);
        }, { passive: true });

        update();
    }

    document.addEventListener('DOMContentLoaded', () => {
        initTheme();
        initAccentPicker();
        initMobileNavigation();
        initReveal();
        initCounters();
        initTabs();
        initChapterRail();
        initScrollChrome();
    });
})();
