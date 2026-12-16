/* PWA: daftarkan service worker + banner "Pasang Ojekin". */
(function () {
    // Service worker hanya jalan di HTTPS (atau localhost)
    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch((e) => console.warn('SW gagal:', e));
        });
    }

    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (standalone) document.documentElement.classList.add('is-standalone');

    const banner = document.getElementById('install-banner');
    if (!banner || standalone) return;

    const KEY = 'ojekin-install-dismissed';
    const dismissed = () => { try { return Number(localStorage.getItem(KEY)) > Date.now(); } catch (e) { return false; } };
    if (dismissed()) return;

    const text = banner.querySelector('.install-text');
    const btn = banner.querySelector('.install-btn');
    const close = banner.querySelector('.install-close');

    close.addEventListener('click', () => {
        banner.hidden = true;
        try { localStorage.setItem(KEY, String(Date.now() + 7 * 24 * 3600 * 1000)); } catch (e) { /* abaikan */ }
    });

    // Android / Chrome / Edge: tombol pasang asli
    let deferred = null;
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e;
        btn.hidden = false;
        banner.hidden = false;
    });
    btn.addEventListener('click', async () => {
        if (!deferred) return;
        deferred.prompt();
        const choice = await deferred.userChoice;
        deferred = null;
        banner.hidden = true;
        if (choice.outcome === 'accepted' && window.Ojekin) window.Ojekin.toast('Ojekin dipasang di layar utama 🎉');
    });
    window.addEventListener('appinstalled', () => { banner.hidden = true; });

    // iPhone / iPad (Safari): tidak ada tombol pasang, beri petunjuk
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (ios) {
        text.innerHTML = '<b>Pasang Ojekin di iPhone</b><small>Ketuk <span class="ios-share">⎋</span> Bagikan, lalu <b>Tambah ke Layar Utama</b>.</small>';
        btn.hidden = true;
        banner.hidden = false;
    }
})();
