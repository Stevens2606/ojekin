/* Beranda driver: online/offline, kirim GPS selama online, pesanan masuk + terima. */
(function () {
    const { api, toast, escapeHtml, rupiah, syncList, setOffer, noOverlap, isEmulatorPos } = window.Ojekin;
    const cfg = window.OJEKIN_DRIVER_HOME;
    const $ = (id) => document.getElementById(id);
    let online = cfg.online;
    let gpsWatch = null;
    const HEARTBEAT_MS = 60000; // kirim ulang walau diam, supaya tetap dianggap online
    let lastSent = 0;
    let lastPos = null;
    let busy = false;

    function setOnlineUi() {
        $('status-title').textContent = online ? 'Kamu sedang online' : 'Kamu sedang offline';
        $('status-sub').textContent = online ? 'Pesanan terdekat akan muncul di bawah.' : 'Nyalakan untuk mulai menerima pesanan.';
        document.querySelector('.home-hero').classList.toggle('is-online', online);
        if (!online && $('incoming-list')) {
            $('incoming-list').innerHTML = '';
            $('incoming-empty').hidden = false;
            $('incoming-empty').textContent = 'Nyalakan status online untuk melihat pesanan masuk.';
        }
    }

    $('online-switch').addEventListener('change', async (e) => {
        const want = e.target.checked;
        e.target.disabled = true;
        try {
            const res = await api(cfg.urls.status, 'POST', { online: want });
            online = res.is_online;
            setOnlineUi();
            if (online) { startGps(); poll(); toast('Kamu online. Semangat narik! 🏍️'); }
            else stopGps();
        } catch (err) {
            e.target.checked = !want;
            toast(err.message, true);
        } finally {
            e.target.disabled = false;
        }
    });

    // GPS: kirim posisi paling sering tiap 10 detik selama online
    function startGps() {
        if (gpsWatch !== null || !navigator.geolocation) return;
        gpsWatch = navigator.geolocation.watchPosition((p) => {
            const now = Date.now();
            const pos = { lat: p.coords.latitude, lng: p.coords.longitude };
            if (isEmulatorPos(pos)) return;
            lastPos = pos;
            if (now - lastSent >= 10000) sendPos();
        }, () => { /* tanpa GPS tetap pakai lokasi terakhir; untuk tes pakai Mode simulasi di peta kerja */ },
        { enableHighAccuracy: true, maximumAge: 10000, timeout: 20000 });
    }
    function sendPos() {
        lastSent = Date.now();
        api(cfg.urls.location, 'POST', lastPos).catch(() => {});
    }
    setInterval(() => {
        if (online && lastPos && Date.now() - lastSent >= HEARTBEAT_MS) sendPos();
    }, 5000);
    function stopGps() {
        lastPos = null;
        if (gpsWatch !== null) navigator.geolocation.clearWatch(gpsWatch);
        gpsWatch = null;
    }

    function createIncoming(r) {
        const li = document.createElement('li');
        li.className = 'incoming';
        li.innerHTML = `
            <div class="offer-badge" data-offer hidden></div>
            <div class="incoming-top">
                <b>${escapeHtml(r.passenger ? r.passenger.name : 'Penumpang')}</b>
                <span class="incoming-price">${escapeHtml(r.price_label || rupiah(r.price))}</span>
            </div>
            <div class="route-lines">
                <div><span class="dot pickup"></span> ${escapeHtml(r.pickup.address || 'Titik jemput')}</div>
                <div><span class="dot dest"></span> ${escapeHtml(r.dest.address || 'Tujuan')}</div>
            </div>
            <div class="incoming-foot">
                <small class="muted" data-distance></small>
                <button type="button" class="btn btn-primary btn-sm" data-accept="${r.id}">Terima</button>
            </div>`;
        return li;
    }

    function render(list, locationStale = false) {
        const ul = $('incoming-list');
        if (!ul) return;
        $('incoming-empty').hidden = list.length > 0;
        $('incoming-empty').textContent = locationStale
            ? 'Posisimu belum diketahui atau sudah lama. Nyalakan GPS' + (cfg.simulation ? ', atau pakai Mode simulasi di peta kerja.' : '.')
            : 'Menunggu pesanan dalam radius 10 km…';
        const km = (n) => `${String(n).replace('.', ',')} km`;
        syncList(ul, list, {
            create: createIncoming,
            update: (li, r) => {
                setOffer(li, r.offer_seconds_left);
                li.querySelector('[data-distance]').textContent =
                    (r.distance_to_pickup_km !== null ? `📍 ${km(r.distance_to_pickup_km)} darimu · ` : '') + `${km(r.distance_km)} perjalanan`;
            },
        });
    }

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-accept]');
        if (!btn || busy) return;
        busy = true;
        btn.disabled = true;
        btn.textContent = 'Menerima…';
        try {
            await api(cfg.urls.accept.replace('__ID__', btn.dataset.accept), 'POST');
            toast('Pesanan diterima! Membuka peta…');
            window.location.href = cfg.urls.map;
        } catch (err) {
            toast(err.message, true);
            btn.disabled = false;
            btn.textContent = 'Terima';
            busy = false;
            poll();
        }
    });

    const poll = noOverlap(async () => {
        if (!online || cfg.hasActive || document.hidden) return;
        try {
            const res = await api(cfg.urls.feed);
            if (!online || busy) return; // sudah offline / sedang menerima pesanan
            if (res.active) { window.location.href = cfg.urls.map; return; }
            render(res.nearby || [], res.location_stale);
        } catch (e) { /* coba lagi */ }
    });

    setOnlineUi();
    if (online) { startGps(); poll(); }
    setInterval(poll, 4000);
})();
