<script>
    (function () {
        var root = document.documentElement;
        var theme = 'light';

        try {
            theme = window.localStorage.getItem('theme') === 'dark' ? 'dark' : 'light';
        } catch (error) {
            // Storage may be unavailable; keep the light theme.
        }

        root.classList.toggle('dark', theme === 'dark');
        root.setAttribute('data-color-scheme', theme);
        root.dataset.theme = theme;
        root.style.colorScheme = theme;
    })();
</script>
