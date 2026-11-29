{{--
    Tema terang/gelap. Dipasang inline di <head> SEBELUM CSS supaya class "dark" sudah ada di <html>
    sebelum halaman digambar (tidak ada kedipan tema salah). Pilihan pengguna disimpan di localStorage
    ("thriftlo-theme": "light"/"dark"); kalau belum pernah memilih, ikut prefers-color-scheme sistem.
    Tombol apa pun dengan [data-theme-toggle] menukar tema (lihat components/theme-toggle).
--}}
<meta name="color-scheme" content="light dark">
<script>
    (function () {
        var root = document.documentElement, KEY = 'thriftlo-theme';
        var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
        function stored() { try { var v = localStorage.getItem(KEY); return v === 'dark' || v === 'light' ? v : null; } catch (e) { return null; } }
        function apply(theme) {
            root.classList.toggle('dark', theme === 'dark');
            root.style.colorScheme = theme;
            var buttons = document.querySelectorAll('[data-theme-toggle]');
            for (var i = 0; i < buttons.length; i++) {
                buttons[i].setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
                buttons[i].setAttribute('aria-label', theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap');
                buttons[i].setAttribute('title', theme === 'dark' ? 'Mode terang' : 'Mode gelap');
            }
            document.dispatchEvent(new CustomEvent('thriftlo:theme', { detail: { theme: theme } }));
        }
        function current() { return stored() || (media && media.matches ? 'dark' : 'light'); }
        apply(current());

        window.thriftloTheme = {
            current: function () { return root.classList.contains('dark') ? 'dark' : 'light'; },
            toggle: function () {
                var next = this.current() === 'dark' ? 'light' : 'dark';
                try { localStorage.setItem(KEY, next); } catch (e) {}
                apply(next);
            },
        };

        document.addEventListener('click', function (event) {
            var button = event.target.closest ? event.target.closest('[data-theme-toggle]') : null;
            if (button) { event.preventDefault(); window.thriftloTheme.toggle(); }
        });
        // Label tombol disesuaikan setelah DOM siap; tema sistem diikuti selama pengguna belum memilih
        document.addEventListener('DOMContentLoaded', function () { apply(current()); });
        if (media && media.addEventListener) {
            media.addEventListener('change', function () { if (!stored()) { apply(current()); } });
        }
    })();
</script>
