<script>
    // Penghitung karakter Project Name (42) dan Description (1000). Batas keras dijaga maxlength di input dan validasi di server.
    (function () {
        if (window.__softLimitReady) return;
        window.__softLimitReady = true;
        function refresh(el) {
            var limit = parseInt(el.getAttribute('data-soft-limit'), 10);
            var hint = el.parentNode.querySelector('[data-soft-hint]');
            if (!limit || !hint) return;
            var n = el.value.length;
            hint.querySelector('[data-soft-count]').textContent = n;
            hint.className = 'mt-1 text-xs ' + (n > limit ? 'text-amber-600 font-medium' : 'text-gray-400');
        }
        document.addEventListener('input', function (e) {
            if (e.target && e.target.getAttribute && e.target.getAttribute('data-soft-limit')) refresh(e.target);
        });
        function init() { document.querySelectorAll('[data-soft-limit]').forEach(refresh); }
        document.addEventListener('DOMContentLoaded', init);
        init();
    })();
</script>
