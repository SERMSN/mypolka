<script>
    (function () {
        var root = document.documentElement;
        var accents = ['brand', 'green', 'blue', 'purple', 'red'];
        var selected = null;

        try {
            selected = window.localStorage.getItem('mypolka-accent');
        } catch (error) {
            // Storage may be unavailable; the default accent still works.
        }

        root.dataset.accent = accents.indexOf(selected) !== -1 ? selected : 'brand';
    })();
</script>
