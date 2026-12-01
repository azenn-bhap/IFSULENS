/* Diselesaikan sebelum halaman digambar (dimuat sinkron di <head>) supaya tidak berkedip.
   data-theme = pilihan user (light | dark | auto); data-mode = hasil yang dipakai CSS (light | dark). */
(function () {
    var root = document.documentElement;
    var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    function apply() {
        var theme = root.getAttribute('data-theme') || 'light';
        var mode = theme === 'auto' ? (mq && mq.matches ? 'dark' : 'light') : theme;
        root.setAttribute('data-mode', mode === 'dark' ? 'dark' : 'light');
    }
    apply();
    if (mq && mq.addEventListener) mq.addEventListener('change', apply);
    window.applyTheme = function (theme) { root.setAttribute('data-theme', theme); apply(); };
})();
