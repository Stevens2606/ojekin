/* Halaman driver: online/offline, kirim GPS, lihat & terima pesanan, ubah status. */
(function () {
    const { api, toast, escapeHtml, createMap, icons, fitOptions, createRouteLine, bindZoomBar, createLiveLeg, etaText, etaHtml, distKm, fetchRoute, createChat, syncList, setOffer, noOverlap, DEFAULT_POS, isEmulatorPos } = window.Ojekin;
    const cfg = window.OJEKIN_DRIVER;
    const POLL_MS = 3000;       // ambil daftar pesanan
    const LOCATION_MS = 5000;   // kirim lokasi GPS
    const HEARTBEAT_MS = 60000; // kirim ulang walau diam, supaya tetap dianggap online

    const $ = (id) => document.getElementById(id);
    const savedPos = { lat: cfg.driver.lat, lng: cfg.driver.lng };
    const hasPos = savedPos.lat !== null && savedPos.lng !== null && !isEmulatorPos(savedPos);
    const startPos = hasPos ? savedPos : { ...DEFAULT_POS };
    const map = createMap('map', [startPos.lat, startPos.lng], 15);
    const routeLine = createRouteLine(map);
    const liveLeg = createLiveLeg(map);
    const chat = createChat(cfg.urls.chat, [
        'Saya sudah di titik jemput',
        'Saya sedang menuju lokasimu',
        'Mohon tunggu sebentar, jalan macet',
        'Saya pakai jaket hijau Ojekin',
    ]);
    let etaState = null;

    const state = {
        online: cfg.driver.is_online,
        simulation: false,
        pos: startPos,
        live: false,                  // true kalau pos berasal dari GPS / mode simulasi; hanya itu yang dikirim ke server
        lastSent: null,
        lastSentAt: 0,
        locationStale: false,         // server belum punya posisi terbaru
        gpsWatch: null,
        me: null,                     // marker posisi driver
        active: null,                 // pesanan yang sedang dikerjakan
        activeLayers: [],
        actions: 0,                   // naik tiap aksi driver berhasil; jawaban polling yang lebih tua diabaikan
    };

    // ---------- Marker posisi saya ----------
    function drawMe() {
        if (state.active) setTimeout(updateDriverEta, 0);
        if (state.me) {
            state.me.setLatLng([state.pos.lat, state.pos.lng]);
            state.me.setIcon(icons.bike(!state.online));
        } else {
            state.me = L.marker([state.pos.lat, state.pos.lng], { icon: icons.bike(!state.online), zIndexOffset: 1000 })
                .bindTooltip('Posisi saya').addTo(map);
        }
    }
    drawMe();

    $('btn-center').addEventListener('click', () => {
        map.setView([state.pos.lat, state.pos.lng], 16);
        if (!state.live && !hasPos) toast('Posisi belum diketahui. Izinkan GPS' + (cfg.urls.simTarget ? ' atau pakai mode simulasi.' : '.'), true);
    });

    // ---------- Online / offline ----------
    function renderOnline() {
        $('online-switch').checked = state.online;
        $('online-text').textContent = state.online ? 'Online — siap menerima pesanan' : 'Offline';
        $('online-text').style.color = state.online ? 'var(--green-dark)' : '';
        drawMe();
    }
    renderOnline();

    $('online-switch').addEventListener('change', async (e) => {
        const wanted = e.target.checked;
        e.target.disabled = true;
        $('online-text').textContent = 'Mengubah status…';
        try {
            const res = await api(cfg.urls.status, 'POST', { online: wanted });
            state.actions++;
            state.online = res.is_online;
            toast(state.online ? 'Kamu online. Semangat narik!' : 'Kamu offline.');
            if (state.online) { startGps(); sendLocation(true); }
            else { stopGps(); state.live = state.simulation; } // posisi lama jangan dikirim saat online lagi
            poll();
        } catch (err) {
            toast(err.message, true);
        } finally {
            e.target.disabled = false;
            renderOnline();
        }
    });

    // ---------- GPS asli ----------
    let gpsWarned = false; // cukup sekali sampai GPS berhasil, jangan tiap laporan GPS
    function gpsUnavailable() {
        if (gpsWarned) return;
        gpsWarned = true;
        toast('GPS tidak tersedia. ' + (cfg.urls.simTarget ? 'Nyalakan "Mode simulasi" untuk tes di laptop.' : 'Izinkan akses lokasi di browser.'), true);
    }

    function startGps() {
        if (state.simulation || state.gpsWatch !== null || !navigator.geolocation) return;
        state.gpsWatch = navigator.geolocation.watchPosition(
            (p) => {
                if (state.simulation) return;
                const pos = { lat: p.coords.latitude, lng: p.coords.longitude };
                if (isEmulatorPos(pos)) return gpsUnavailable();
                const first = !state.live;
                state.pos = pos;
                state.live = true;
                gpsWarned = false;
                drawMe();
                if (first) map.setView([state.pos.lat, state.pos.lng], 16);
            },
            gpsUnavailable,
            { enableHighAccuracy: true, maximumAge: 3000, timeout: 15000 }
        );
    }
    function stopGps() {
        if (state.gpsWatch !== null) navigator.geolocation.clearWatch(state.gpsWatch);
        state.gpsWatch = null;
    }

    /** Kirim lokasi ke server (dipanggil tiap 5 detik). */
    async function sendLocation(force = false) {
        if (!state.live) return;
        if (!state.online && !state.active) return;
        const same = state.lastSent && state.lastSent.lat === state.pos.lat && state.lastSent.lng === state.pos.lng;
        if (same && !force && Date.now() - state.lastSentAt < HEARTBEAT_MS) return;
        try {
            await api(cfg.urls.location, 'POST', state.pos);
            state.lastSent = { ...state.pos };
            state.lastSentAt = Date.now();
        } catch (e) { /* coba lagi nanti */ }
    }
    setInterval(noOverlap(() => sendLocation()), LOCATION_MS);

    // ---------- Mode simulasi ----------
    $('sim-switch')?.addEventListener('change', (e) => {
        state.simulation = e.target.checked;
        $('sim-banner').hidden = !state.simulation;
        updateSimTools();
        if (!state.simulation) stopAutoDrive();
        state.live = state.simulation; // setelah simulasi dimatikan, tunggu GPS asli lagi
        if (state.simulation) { stopGps(); sendLocation(true); }
        else if (state.online || state.active) startGps();
    });

    map.on('click', (e) => {
        if (!state.simulation) return;
        state.pos = { lat: e.latlng.lat, lng: e.latlng.lng };
        drawMe();
        sendLocation(true); // langsung kirim supaya penumpang cepat melihatnya
    });

    // ---------- Daftar pesanan terdekat ----------
    function clearLayers(list) {
        list.forEach(l => map.removeLayer(l));
        list.length = 0;
    }

    const nearbyMarkers = new Map();    // id pesanan -> marker titik jemput

    function removeNearbyMarker(id) {
        const marker = nearbyMarkers.get(String(id));
        if (marker) map.removeLayer(marker);
        nearbyMarkers.delete(String(id));
    }

    function createOrderItem(r) {
        const li = document.createElement('li');
        li.className = 'order-item';
        li.innerHTML = `
            <div class="offer-badge" data-offer hidden></div>
            <div class="order-meta">
                <span data-distance></span>
                <b>${escapeHtml(r.price_label)}</b>
            </div>
            <div class="route-lines">
                <div><span class="dot pickup"></span><span>${escapeHtml(r.pickup.address || 'Titik jemput')}</span></div>
                <div><span class="dot dest"></span><span>${escapeHtml(r.dest.address || 'Tujuan')}</span></div>
            </div>
            <div class="order-meta"><span class="muted">${escapeHtml(r.passenger ? r.passenger.name : '')} · ${r.distance_km.toLocaleString('id-ID')} km</span>${payTag(r)}</div>
            <button type="button" class="btn btn-primary btn-block btn-sm">Terima pesanan</button>`;
        li.querySelector('button').addEventListener('click', (e) => acceptRide(r.id, e.currentTarget));
        li.addEventListener('mouseenter', () => map.panTo([r.pickup.lat, r.pickup.lng]));
        nearbyMarkers.set(String(r.id),
            L.marker([r.pickup.lat, r.pickup.lng], { icon: icons.pickup() })
                .bindTooltip(`${escapeHtml(r.price_label)} · ${escapeHtml(r.pickup.address || '')}`).addTo(map));
        return li;
    }

    function renderNearby(rides) {
        const list = state.online ? rides : [];
        syncList($('order-list'), list, {
            create: createOrderItem,
            update: (li, r) => {
                setOffer(li, r.offer_seconds_left);
                li.querySelector('[data-distance]').textContent = r.distance_to_pickup_km !== null
                    ? `📍 ${r.distance_to_pickup_km.toLocaleString('id-ID')} km darimu` : '';
            },
            remove: (li) => removeNearbyMarker(li.dataset.key),
        });
        $('order-empty').hidden = list.length > 0;
        $('order-empty').textContent = state.online && state.locationStale
            ? 'Posisimu belum diketahui atau sudah lama. Nyalakan GPS' + (cfg.urls.simTarget ? ' (atau Mode simulasi)' : '') + ' untuk melihat pesanan.'
            : state.online
            ? 'Belum ada pesanan di sekitarmu (radius 10 km). Menunggu…'
            : 'Nyalakan status online untuk menerima pesanan.';
    }

    async function acceptRide(id, btn) {
        btn.disabled = true;
        btn.textContent = 'Menerima…';
        try {
            await sendLocation(true);
            const res = await api(cfg.urls.accept.replace('__ID__', id), 'POST');
            state.actions++;
            toast('Pesanan diterima! Segera jemput penumpang.');
            showActive(res.active, true);
        } catch (e) {
            toast(e.message, true);
            btn.disabled = false;
            btn.textContent = 'Terima pesanan';
            poll();
        }
    }

    function payTag(r) {
        return r.payment_method === 'wallet'
            ? '<span class="pay-tag">👛 OjekinPay</span>'
            : '<span class="pay-tag cash">💵 Tunai</span>';
    }

    // ---------- Sampai di titik jemput & waktu tunggu penumpang ----------
    let waitTimer = null;

    function waitSection(r) {
        if (!r.arrived) {
            return `<button type="button" class="btn btn-block arrive-btn" id="btn-arrive">📍 Saya sudah sampai di titik jemput</button>`;
        }
        return `
            <div class="wait-box">
                <div><b>Menunggu penumpang</b><small id="wait-note">Penumpang sudah diberi tahu kamu tiba.</small></div>
                <span class="wait-clock" id="wait-left">--:--</span>
            </div>
            <button type="button" class="btn btn-danger btn-block" id="btn-noshow" disabled>Batalkan: penumpang tidak datang</button>`;
    }

    function bindWaitSection(r) {
        clearInterval(waitTimer);
        const arriveBtn = $('btn-arrive');
        if (arriveBtn) {
            arriveBtn.addEventListener('click', async () => {
                arriveBtn.disabled = true;
                try {
                    await sendLocation(true);
                    const res = await api(cfg.urls.arrive.replace('__ID__', r.id), 'POST');
                    state.actions++;
                    toast('Penumpang diberi tahu kamu sudah tiba 📍');
                    showActive(res.active);
                } catch (err) {
                    toast(err.message, true);
                    arriveBtn.disabled = false;
                }
            });
        }
        const left = $('wait-left');
        if (!left) return;
        const deadline = Date.now() + Math.max(0, r.wait_seconds_left || 0) * 1000;
        const tick = () => {
            const s = Math.max(0, Math.round((deadline - Date.now()) / 1000));
            left.textContent = `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
            if (s === 0) {
                clearInterval(waitTimer);
                $('btn-noshow').disabled = false;
                $('wait-note').textContent = 'Waktu tunggu habis. Kamu boleh membatalkan tanpa sanksi.';
                left.classList.add('done');
            }
        };
        tick();
        waitTimer = setInterval(tick, 1000);
        $('btn-noshow').addEventListener('click', async (e) => {
            if (!confirm('Batalkan pesanan karena penumpang tidak datang? Penumpang akan dikenai biaya pembatalan.')) return;
            e.target.disabled = true;
            try {
                const res = await api(cfg.urls.noShow.replace('__ID__', r.id), 'POST');
                state.actions++;
                toast(res.message || 'Pesanan dibatalkan.');
                state.active = null;
                showActive(null);
                poll();
            } catch (err) {
                toast(err.message, true);
                e.target.disabled = false;
            }
        });
    }

    // ---------- Waktu tiba (ETA) ----------
    async function updateDriverEta() {
        const r = state.active;
        if (!r || !state.pos) { liveLeg.clear(); return; }
        const mode = r.status === 'accepted' ? 'pickup' : 'dest';
        liveLeg.setColor(mode === 'pickup' ? '#2f6fdf' : '#0b8a4a');
        const eta = await liveLeg.update(state.pos, mode === 'pickup' ? r.pickup : r.dest);
        if (!state.active || state.active.id !== r.id || state.active.status !== r.status) return;
        etaState = { mode, text: etaText(eta, mode) };
        if (etaState.text && mode === 'pickup' && !eta.arrived) {
            etaState.text.title = `Ke titik jemput ± ${eta.minutes} menit`;
        } else if (etaState.text && mode === 'dest' && !eta.arrived) {
            etaState.text.title = `Ke tujuan ± ${eta.minutes} menit`;
        } else if (etaState.text && mode === 'pickup' && eta.arrived) {
            etaState.text.title = 'Kamu sudah di titik jemput';
            etaState.text.sub = 'Tekan "Penumpang sudah dijemput" setelah penumpang naik';
        } else if (etaState.text && mode === 'dest' && eta.arrived) {
            etaState.text.title = 'Kamu sudah sampai di tujuan';
            etaState.text.sub = 'Tekan "Selesaikan perjalanan"';
        }
        const slot = document.getElementById('eta-slot');
        if (slot) slot.innerHTML = etaHtml(etaState.text, mode);
    }

    // ---------- Tombol zoom cepat ----------
    function activeBounds() {
        const r = state.active;
        if (!r) return null;
        const b = L.latLngBounds([[r.pickup.lat, r.pickup.lng], [r.dest.lat, r.dest.lng]]);
        if (state.pos) b.extend([state.pos.lat, state.pos.lng]);
        if (routeLine.bounds()) b.extend(routeLine.bounds());
        if (liveLeg.bounds()) b.extend(liveLeg.bounds());
        return b;
    }
    const zoomBar = bindZoomBar(map, $('zoom-bar'), {
        pickup: () => state.active && L.latLng(state.active.pickup.lat, state.active.pickup.lng),
        dest: () => state.active && L.latLng(state.active.dest.lat, state.active.dest.lng),
        route: activeBounds,
    });

    // ---------- Pesanan aktif ----------
    function showActive(ride, fit = false) {
        const prev = state.active;
        state.active = ride;
        if (!ride || (prev && (prev.id !== ride.id || prev.status !== ride.status))) stopAutoDrive();
        setTimeout(updateSimTools, 0);

        if (!ride) {
            $('panel-active').hidden = true;
            $('panel-nearby').hidden = false;
            clearLayers(state.activeLayers);
            routeLine.clear();
            chat.stop();
            clearInterval(waitTimer);
            liveLeg.clear();
            etaState = null;
            zoomBar.refresh();
            if (prev) {
                toast('Pesanan sudah dibatalkan (oleh penumpang atau admin).', true);
            }
            return;
        }

        $('panel-nearby').hidden = true;
        $('panel-active').hidden = false;
        renderNearby([]);

        if (!prev || prev.id !== ride.id) {
            clearLayers(state.activeLayers);
            state.activeLayers.push(
                L.marker([ride.pickup.lat, ride.pickup.lng], { icon: icons.pickup() }).bindTooltip('Jemput').addTo(map),
                L.marker([ride.dest.lat, ride.dest.lng], { icon: icons.dest() }).bindTooltip('Tujuan').addTo(map)
            );
            routeLine.show(ride.pickup, ride.dest).then(() => zoomBar.refresh());
            fit = true;
        }
        if (fit) map.fitBounds(activeBounds(), fitOptions());
        zoomBar.refresh();

        renderActive(ride);
        chat.watch(ride.id, ride.passenger && ride.passenger.name);
        chat.applyBadge();
        updateDriverEta();
        startGps();
    }

    function renderActive(r) {
        const p = r.passenger || {};
        const next = r.status === 'accepted'
            ? { label: '✅ Penumpang sudah dijemput', url: cfg.urls.pickup, hint: r.arrived ? 'Tekan "Penumpang sudah dijemput" setelah penumpang naik.' : 'Menuju titik jemput (penanda hijau). Tekan "sudah sampai" begitu tiba.' }
            : { label: '🏁 Selesaikan perjalanan', url: cfg.urls.complete, hint: r.payment_method === 'wallet'
                ? 'Antar penumpang ke tujuan (penanda merah). Sudah dibayar lewat OjekinPay, jangan tagih tunai.'
                : `Antar penumpang ke tujuan (penanda merah). Tagih tunai ${r.price_label} saat tiba.` };

        $('panel-active').innerHTML = `
            <div class="ride-box">
                <div class="ride-head">
                    <h2 style="margin:0">Pesanan #${r.id}</h2>
                    <span class="status-pill status-${r.status}">${escapeHtml(r.status_label)}</span>
                </div>
                <div id="eta-slot"${r.status === 'accepted' && r.arrived ? ' hidden' : ''}>${etaHtml(etaState && etaState.mode === (r.status === 'accepted' ? 'pickup' : 'dest') ? etaState.text : null, r.status === 'accepted' ? 'pickup' : 'dest')}</div>
                <div class="driver-card clickable" data-profile-id="${p.id}" role="button" tabindex="0" title="Lihat profil penumpang">
                    <div class="avatar">🧍</div>
                    <div class="driver-card-info">
                        <b>${escapeHtml(p.name || 'Penumpang')}</b><br>
                        ${p.phone ? `<a href="tel:${escapeHtml(p.phone)}">${escapeHtml(p.phone)}</a>` : ''}
                    </div>
                    <span class="profile-link">Profil ›</span>
                </div>
                <button type="button" class="btn btn-block chat-btn" data-chat-open>
                    💬 Chat dengan ${escapeHtml((p.name || 'penumpang').split(' ')[0])}
                    <span class="chat-badge" data-chat-badge hidden></span>
                </button>
                <div class="route-lines">
                    <div><span class="dot pickup"></span><span>${escapeHtml(r.pickup.address || 'Titik jemput')}</span></div>
                    <div><span class="dot dest"></span><span>${escapeHtml(r.dest.address || 'Tujuan')}</span></div>
                </div>
                <div class="quote" style="margin:0">
                    <div><small>Jarak</small><br><b>${r.distance_km.toLocaleString('id-ID')} km</b></div>
                    <div style="text-align:right"><small>${r.payment_method === 'wallet' ? 'Dibayar OjekinPay' : 'Terima tunai'}</small><br><span class="price">${r.price_label}</span></div>
                </div>
                <p class="hint" style="margin:0">${next.hint}</p>
                ${r.status === 'accepted' ? waitSection(r) : ''}
                <button type="button" class="btn btn-primary btn-block" id="btn-next">${next.label}</button>
            </div>`;
        bindWaitSection(r);

        $('btn-next').addEventListener('click', async (e) => {
            e.target.disabled = true;
            try {
                await sendLocation(true);
                const res = await api(next.url.replace('__ID__', r.id), 'POST');
                state.actions++;
                if (res.active.status === 'completed') {
                    toast(res.active.payment_method === 'wallet'
                        ? `Perjalanan selesai. ${res.active.driver_earning_label} masuk ke saldo OjekinPay-mu 🎉`
                        : `Perjalanan selesai. Terima tunai ${res.active.price_label} dari penumpang 🎉`);
                    state.active = null;
                    showActive(null);
                    poll();
                } else {
                    toast('Status diperbarui.');
                    showActive(res.active);
                }
            } catch (err) {
                toast(err.message, true);
                e.target.disabled = false;
                poll();
            }
        });
    }

    // ---------- Polling tiap 3 detik ----------
    const poll = noOverlap(async () => {
        if (document.hidden) return;
        try {
            const actions = state.actions;
            const res = await api(cfg.urls.feed);
            if (actions !== state.actions) return; // data dari sebelum aksi terakhir
            if (res.active) {
                const changed = !state.active || state.active.id !== res.active.id || state.active.status !== res.active.status;
                if (changed) showActive(res.active);
                else { state.active = res.active; updateDriverEta(); }
            } else {
                if (state.active) showActive(null);
                state.locationStale = res.location_stale;
                renderNearby(res.nearby);
            }
        } catch (e) { /* coba lagi nanti */ }
    });
    setInterval(poll, POLL_MS);

    // ---------- Alat simulasi: pindah ke dekat pesanan & jalan otomatis ----------
    const BASE_KMH = 30;          // kecepatan motor di kota
    const TICK_MS = 500;          // gerakan marker
    const SEND_EVERY_MS = 2000;   // kirim lokasi ke server saat jalan otomatis
    const drive = { timer: null, path: null, cum: null, total: 0, done: 0, lastSend: 0, target: null };

    function updateSimTools() {
        const box = $('sim-tools');
        if (!box) return;
        box.hidden = !state.simulation;
        if (!state.simulation) return;
        const r = state.active;
        $('sim-jump').hidden = !!r;
        $('sim-drive').hidden = !r;
        if (r) {
            const label = r.status === 'accepted' ? 'titik jemput' : 'tujuan';
            $('sim-go').textContent = drive.timer ? '⏸ Berhenti' : `▶ Jalan otomatis ke ${label}`;
        }
        if (!drive.timer) {
            $('sim-status').textContent = r
                ? 'Motor akan mengikuti rute jalan. Penumpang melihat posisi & waktu tibanya berkurang.'
                : 'Klik peta untuk menggeser posisi, atau pindah langsung ke dekat pesanan.';
        }
    }

    $('sim-jump') && $('sim-jump').addEventListener('click', async () => {
        if (!cfg.urls.simTarget) return;
        if (!state.online) return toast('Nyalakan status Online dulu.', true);
        try {
            const res = await api(cfg.urls.simTarget);
            if (!res.ride) return toast('Belum ada pesanan yang mencari driver. Pesan dulu dari akun penumpang.', true);
            // Taruh motor ±700 m dari titik jemput supaya ada jarak untuk dijemput
            const p = res.ride.pickup;
            state.pos = { lat: p.lat + 0.005, lng: p.lng + 0.003 };
            drawMe();
            map.setView([state.pos.lat, state.pos.lng], 15);
            await sendLocation(true);
            toast(`Pindah ke dekat pesanan #${res.ride.id}. Sebentar lagi pesanan muncul di daftar.`);
            poll();
        } catch (e) {
            toast(e.message, true);
        }
    });

    $('sim-go') && $('sim-go').addEventListener('click', () => {
        if (drive.timer) { stopAutoDrive(); toast('Jalan otomatis dihentikan.'); }
        else startAutoDrive();
    });

    async function startAutoDrive() {
        const r = state.active;
        if (!r || !state.pos) return;
        const target = r.status === 'accepted' ? r.pickup : r.dest;
        if (distKm(state.pos, target) < 0.03) return toast('Kamu sudah di lokasi.');

        $('sim-status').textContent = 'Mengambil rute jalan…';
        const route = await fetchRoute(state.pos, target);
        if (state.active !== r && (!state.active || state.active.id !== r.id)) return;

        const pts = (route && route.coords && route.coords.length > 1)
            ? route.coords.map(([lat, lng]) => ({ lat, lng }))
            : [state.pos, { lat: target.lat, lng: target.lng }];
        pts[0] = { ...state.pos };
        pts.push({ lat: target.lat, lng: target.lng });

        const cum = [0];
        for (let i = 1; i < pts.length; i++) cum.push(cum[i - 1] + distKm(pts[i - 1], pts[i]));
        Object.assign(drive, { path: pts, cum, total: cum[cum.length - 1], done: 0, lastSend: 0, target: r.status });

        drive.timer = setInterval(stepAutoDrive, TICK_MS);
        updateSimTools();
    }

    function stepAutoDrive() {
        const speed = BASE_KMH * Number($('sim-speed').value || 1);      // km/jam
        drive.done = Math.min(drive.total, drive.done + speed * (TICK_MS / 3600000));

        // Cari segmen tempat motor berada sekarang, lalu interpolasi
        let i = 1;
        while (i < drive.cum.length - 1 && drive.cum[i] < drive.done) i++;
        const a = drive.path[i - 1], b = drive.path[i];
        const seg = drive.cum[i] - drive.cum[i - 1] || 1;
        const t = Math.max(0, Math.min(1, (drive.done - drive.cum[i - 1]) / seg));
        state.pos = { lat: a.lat + (b.lat - a.lat) * t, lng: a.lng + (b.lng - a.lng) * t };
        drawMe();

        const left = drive.total - drive.done;
        $('sim-status').textContent = `Jalan otomatis ${$('sim-speed').value}× · sisa ${left < 1 ? Math.round(left * 1000) + ' m' : left.toFixed(1).replace('.', ',') + ' km'}`;

        const now = Date.now();
        if (now - drive.lastSend >= SEND_EVERY_MS || left <= 0) {
            drive.lastSend = now;
            sendLocation(true);
        }

        if (left <= 0) {
            const wasPickup = drive.target === 'accepted';
            stopAutoDrive();
            toast(wasPickup ? 'Sampai di titik jemput 📍 Tekan "Penumpang sudah dijemput".' : 'Sampai di tujuan 🏁 Tekan "Selesaikan perjalanan".');
        }
    }

    function stopAutoDrive() {
        if (drive.timer) clearInterval(drive.timer);
        drive.timer = null;
        updateSimTools();
    }

    // ---------- Mulai ----------
    if (cfg.activeRide) showActive(cfg.activeRide, true);
    if (state.online || state.active) startGps();
    poll();
})();
