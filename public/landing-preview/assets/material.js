(() => {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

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

        const start = performance.now();
        const finish = () => {
            if (element.dataset.countDone === 'true') {
                return;
            }

            element.textContent = `${prefix}${formatNumber(target, decimals)}${suffix}`;
            element.dataset.countDone = 'true';
        };
        const fallback = window.setTimeout(finish, duration + 180);

        function frame(now) {
            if (element.dataset.countDone === 'true') {
                window.clearTimeout(fallback);

                return;
            }

            const progress = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);
            const current = target * eased;

            element.textContent = `${prefix}${formatNumber(current, decimals)}${suffix}`;

            if (progress < 1) {
                requestAnimationFrame(frame);

                return;
            }

            window.clearTimeout(fallback);
            finish();
        }

        requestAnimationFrame(frame);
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
            threshold: 0.16,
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
        }, {
            threshold: 0.5,
        });

        counters.forEach((counter) => observer.observe(counter));
    }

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

    function initTilt() {
        if (reduceMotion) {
            return;
        }

        document.querySelectorAll('[data-parallax]').forEach((element) => {
            const speed = Number.parseFloat(element.dataset.parallax || '0.02');

            window.addEventListener('scroll', () => {
                const rect = element.getBoundingClientRect();

                if (rect.bottom < 0 || rect.top > window.innerHeight) {
                    return;
                }

                const progress = (window.innerHeight - rect.top) / (window.innerHeight + rect.height);
                const offset = (progress - 0.5) * 28 * speed * 100;

                element.style.transform = `translateY(${offset.toFixed(2)}px)`;
            }, { passive: true });
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initReveal();
        initCounters();
        initMobileNavigation();
        initTilt();
    });
})();
