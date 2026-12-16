/* Halaman penumpang: pilih titik di peta, lihat harga, pesan, pantau driver. */
(function () {
    const { api, toast, escapeHtml, createMap, icons, reverseGeocode, moveMarker, fitOptions, createRouteLine, bindZoomBar, createLiveLeg, etaText, etaHtml } = window.Ojekin;
    const cfg = window.OJEKIN_PASSENGER;
    const POLL_MS = 3000;

    const map = createMap('map');
    const $ = (id) => document.getElementById(id);
    const routeLine = createRouteLine(map);
    const liveLeg = createLiveLeg(map);   // sisa rute motor -> jemput / tujuan

    const state = {
        target: 'pickup',                 // titik yang sedang dipilih: pickup | dest
        pickup: null, dest: null,         // { lat, lng, address }
        markers: { pickup: null, dest: null, driver: null },
        line: null,
        ride: null,                       // pesanan aktif (data dari server)
        pollTimer: null,
        quoteSeq: 0,
        eta: null,                        // { mode, text } untuk kotak waktu tiba
    };

    // ---------- Pilih titik ----------
    document.querySelectorAll('.point').forEach(box => {
        box.addEventListener('click', () => setTarget(box.dataset.target));
    });

    function setTarget(t) {
        state.target = t;
        document.querySelectorAll('.point').forEach(b => b.classList.toggle('active', b.dataset.target === t));
        $('hint').textContent = t === 'pickup'
            ? 'Ketik alamat jemput, klik peta, atau tekan "Lokasi saya".'
            : 'Ketik alamat tujuan lalu pilih dari daftar, atau klik peta.';
    }

    map.on('click', (e) => {
        if (state.ride) return; // sedang ada pesanan: peta hanya untuk dilihat
        hideSuggestions();
        setPoint(state.target, e.latlng.lat, e.latlng.lng);
    });

    /** Taruh titik. Kalau alamat sudah diketahui (dari pencarian), tidak perlu cari alamat lagi. */
    async function setPoint(type, lat, lng, knownAddress = null) {
        state[type] = { lat, lng, address: knownAddress };
        placeMarker(type, lat, lng);
        $(type + '-text').value = knownAddress || 'Mencari alamat…';

        // Otomatis pindah ke kotak berikutnya
        if (type === 'pickup' && !state.dest) setTarget('dest');

        drawLine();
        fitPoints();
        requestQuote();

        if (knownAddress) return;
        const address = await reverseGeocode(lat, lng);
        if (state[type] && state[type].lat === lat && state[type].lng === lng) {
            state[type].address = address;
            $(type + '-text').value = address;
        }
    }

    // ---------- Ketik alamat (saran otomatis) ----------
    const search = { timer: null, seq: 0, type: null, results: [], index: -1 };

    document.querySelectorAll('.point-input').forEach(input => {
        const type = input.dataset.target;

        input.addEventListener('focus', () => {
            setTarget(type);
            input.select();
        });

        input.addEventListener('input', () => {
            clearTimeout(search.timer);
            const q = input.value.trim();
            if (q.length < 3) { hideSuggestions(); return; }
            search.timer = setTimeout(() => runSearch(type, q), 350); // tunggu user berhenti mengetik
        });

        input.addEventListener('keydown', (e) => {
            const box = $('suggestions');
            if (box.hidden || !search.results.length) {
                if (e.key === 'Enter') { e.preventDefault(); runSearch(type, input.value.trim()); }
                return;
            }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                const n = search.results.length;
                search.index = (search.index + (e.key === 'ArrowDown' ? 1 : -1) + n) % n;
                highlight();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                choose(search.index >= 0 ? search.index : 0);
            } else if (e.key === 'Escape') {
                hideSuggestions();
            }
        });

        // Kalau kolom ditinggal tanpa memilih, kembalikan teks alamat yang sudah dipilih
        input.addEventListener('blur', () => {
            setTimeout(() => {
                if (document.activeElement && document.activeElement.classList.contains('point-input')) return;
                hideSuggestions();
                input.value = state[type] ? (state[type].address || '') : '';
            }, 200);
        });
    });

    async function runSearch(type, q) {
        if (q.length < 3) return;
        const seq = ++search.seq;
        search.type = type;
        showSuggestionInfo('Mencari…');
        try {
            const results = await geocode(q);
            if (seq !== search.seq) return; // ada ketikan yang lebih baru
            search.results = results;
            search.index = -1;
            renderSuggestions();
        } catch (e) {
            if (seq === search.seq) showSuggestionInfo('Pencarian gagal. Coba lagi atau klik peta.');
        }
    }

    /**
     * Cari alamat dengan Photon (data OpenStreetMap), dibatasi Indonesia
     * dan diprioritaskan yang dekat dengan tengah peta.
     */
    async function geocode(q) {
        const c = map.getCenter();
        const url = 'https://photon.komoot.io/api/?' + new URLSearchParams({
            q, limit: 6, lat: c.lat.toFixed(4), lon: c.lng.toFixed(4), bbox: '94.5,-11.5,141.5,6.5',
        });
        const res = await fetch(url);
        if (!res.ok) throw new Error('search failed');
        const data = await res.json();
        return (data.features || []).map(f => {
            const p = f.properties || {};
            const street = [p.street, p.housenumber].filter(Boolean).join(' ');
            const title = p.name || street || p.district || p.city || 'Lokasi';
            const detail = [p.name && street ? street : null, p.district, p.city || p.county, p.state]
                .filter((v, i, a) => v && v !== title && a.indexOf(v) === i).join(', ');
            return {
                lat: f.geometry.coordinates[1],
                lng: f.geometry.coordinates[0],
                title,
                detail,
                address: [title, detail].filter(Boolean).join(', ').split(',').slice(0, 3).join(',').trim(),
            };
        });
    }

    function renderSuggestions() {
        const box = $('suggestions');
        if (!search.results.length) { showSuggestionInfo('Alamat tidak ditemukan. Coba kata lain atau klik peta.'); return; }
        box.innerHTML = search.results.map((r, i) => `
            <li role="option" data-i="${i}">
                <b>${escapeHtml(r.title)}</b>
                ${r.detail ? `<small>${escapeHtml(r.detail)}</small>` : ''}
            </li>`).join('');
        box.querySelectorAll('li').forEach(li => {
            // mousedown (bukan click) supaya terpilih sebelum input kehilangan fokus
            li.addEventListener('mousedown', (e) => { e.preventDefault(); choose(Number(li.dataset.i)); });
        });
        box.hidden = false;
    }

    function showSuggestionInfo(text) {
        search.results = [];
        const box = $('suggestions');
        box.innerHTML = `<li class="info">${escapeHtml(text)}</li>`;
        box.hidden = false;
    }

    function highlight() {
        $('suggestions').querySelectorAll('li').forEach((li, i) => {
            li.classList.toggle('active', i === search.index);
            if (i === search.index) li.scrollIntoView({ block: 'nearest' });
        });
    }

    function choose(i) {
        const r = search.results[i];
        if (!r) return;
        const type = search.type;
        hideSuggestions();
        $(type + '-text').blur();
        setPoint(type, r.lat, r.lng, r.address);
        // Lanjut ke kolom tujuan kalau masih kosong
        if (type === 'pickup' && !state.dest) setTimeout(() => $('dest-text').focus(), 50);
    }

    function hideSuggestions() {
        clearTimeout(search.timer);
        search.seq++;
        search.results = [];
        search.index = -1;
        $('suggestions').hidden = true;
    }

    function placeMarker(type, lat, lng) {
        if (state.markers[type]) {
            state.markers[type].setLatLng([lat, lng]);
        } else {
            state.markers[type] = L.marker([lat, lng], { icon: icons[type](), draggable: true }).addTo(map);
            state.markers[type].on('dragend', (e) => {
                if (state.ride) return;
                const p = e.target.getLatLng();
                setPoint(type, p.lat, p.lng);
            });
        }
        state.markers[type].dragging[state.ride ? 'disable' : 'enable']();
    }

    /** Gambar rute jemput -> tujuan (jalan sebenarnya bila tersedia). */
    function drawLine(route = null) {
        updateSwap();
        if (state.ride && state.ride.status === 'picked_up') {
            routeLine.clear(); // sisa rute digambar oleh liveLeg
        } else if (state.pickup && state.dest) {
            routeLine.show(state.pickup, state.dest, route).then(() => zoomBar.refresh());
        } else {
            routeLine.clear();
        }
        zoomBar.refresh();
    }

    /** Batas peta yang mencakup semua titik + rute + driver. */
    function allBounds() {
        const pts = [state.pickup, state.dest].filter(Boolean).map(p => [p.lat, p.lng]);
        if (state.markers.driver) pts.push(state.markers.driver.getLatLng());
        if (!pts.length) return null;
        const b = L.latLngBounds(pts);
        if (routeLine.bounds()) b.extend(routeLine.bounds());
        if (liveLeg.bounds()) b.extend(liveLeg.bounds());
        return b;
    }

    function fitPoints() {
        const b = allBounds();
        if (!b) return;
        if (b.getNorthEast().equals(b.getSouthWest())) map.setView(b.getCenter(), Math.max(map.getZoom(), 15));
        else map.fitBounds(b, fitOptions());
    }

    // ---------- Tombol zoom cepat ----------
    const zoomBar = bindZoomBar(map, $('zoom-bar'), {
        pickup: () => state.pickup && L.latLng(state.pickup.lat, state.pickup.lng),
        dest: () => state.dest && L.latLng(state.dest.lat, state.dest.lng),
        driver: () => state.markers.driver && state.markers.driver.getLatLng(),
        route: () => (state.pickup && state.dest) ? allBounds() : null,
    });

    /** Label waktu tempuh (menit dari server). */
    function etaLabel(minutes) {
        const min = Math.max(1, Math.round(minutes || 1));
        return min < 60 ? `${min} menit` : `${Math.floor(min / 60)} j ${min % 60} m`;
    }

    // ---------- Tukar jemput & tujuan ----------
    function updateSwap() {
        $('btn-swap').disabled = !!state.ride || !(state.pickup || state.dest);
    }
    $('btn-swap').addEventListener('click', () => {
        if (state.ride) return;
        const a = state.pickup, b = state.dest;
        state.pickup = b; state.dest = a;
        ['pickup', 'dest'].forEach(type => {
            const p = state[type];
            if (p) {
                placeMarker(type, p.lat, p.lng);
                $(type + '-text').value = p.address || '';
            } else {
                if (state.markers[type]) { map.removeLayer(state.markers[type]); state.markers[type] = null; }
                $(type + '-text').value = '';
            }
        });
        $('btn-swap').classList.remove('spin'); void $('btn-swap').offsetWidth; $('btn-swap').classList.add('spin');
        drawLine();
        fitPoints();
        requestQuote();
    });

    // ---------- GPS ----------
    $('btn-gps').addEventListener('click', () => {
        if (!navigator.geolocation) return toast('Browser tidak mendukung GPS.', true);
        if (state.ride) {
            return navigator.geolocation.getCurrentPosition(p => map.setView([p.coords.latitude, p.coords.longitude], 16));
        }
        toast('Mencari lokasimu…');
        navigator.geolocation.getCurrentPosition(
            (p) => setPoint('pickup', p.coords.latitude, p.coords.longitude),
            () => toast('Lokasi tidak bisa diambil. Izinkan akses lokasi atau klik peta.', true),
            { enableHighAccuracy: true, timeout: 10000 }
        );
    });

    // ---------- Estimasi harga ----------
    async function requestQuote() {
        $('btn-order').disabled = true;
        if (!state.pickup || !state.dest) { $('quote').hidden = true; return; }

        const seq = ++state.quoteSeq;
        try {
            const q = await api(cfg.urls.quote, 'POST', coordsBody());
            if (seq !== state.quoteSeq) return; // sudah ada permintaan yang lebih baru
            $('quote-distance').textContent = q.distance_km.toLocaleString('id-ID') + ' km';
            $('quote-eta').textContent = etaLabel(q.duration_min);
            $('quote-source').textContent = q.source === 'road' ? 'lewat jalan' : 'perkiraan';
            if (q.route) { drawLine({ coords: q.route }); fitPoints(); }
            $('quote-price').textContent = q.price_label;
            $('quote').hidden = false;
            $('btn-order').disabled = false;
        } catch (e) {
            if (seq !== state.quoteSeq) return;
            $('quote').hidden = true;
            toast(e.message, true);
        }
    }

    function coordsBody() {
        return {
            pickup_lat: state.pickup.lat, pickup_lng: state.pickup.lng,
            dest_lat: state.dest.lat, dest_lng: state.dest.lng,
        };
    }

    // ---------- Pesan ----------
    $('btn-order').addEventListener('click', async () => {
        const btn = $('btn-order');
        btn.disabled = true;
        btn.textContent = 'Memesan…';
        try {
            const res = await api(cfg.urls.store, 'POST', {
                ...coordsBody(),
                pickup_address: state.pickup.address,
                dest_address: state.dest.address,
            });
            showRide(res.ride);
            toast('Pesanan dibuat. Mencari driver terdekat…');
        } catch (e) {
            toast(e.message, true);
            btn.disabled = false;
        } finally {
            btn.textContent = 'Pesan Ojek';
        }
    });

    // ---------- Pesanan berjalan ----------
    function showRide(ride) {
        const prevStatus = state.ride ? state.ride.status : null;
        state.ride = ride;

        // Sinkronkan titik dari data server
        state.pickup = ride.pickup;
        state.dest = ride.dest;
        placeMarker('pickup', ride.pickup.lat, ride.pickup.lng);
        placeMarker('dest', ride.dest.lat, ride.dest.lng);
        drawLine();

        updateDriverMarker(ride);
        renderRidePanel(ride);
        updateEta(ride);

        $('panel-order').hidden = true;
        $('panel-ride').hidden = false;

        if (prevStatus === null) fitPoints();
        if (prevStatus && prevStatus !== ride.status) {
            if (ride.status === 'accepted') { toast('Driver ditemukan! 🎉'); fitPoints(); }
            if (ride.status === 'picked_up') toast('Kamu sudah dijemput. Selamat jalan!');
            if (ride.status === 'completed') toast('Perjalanan selesai. Terima kasih!');
            if (ride.status === 'cancelled') toast('Pesanan dibatalkan.');
        }

        if (['completed', 'cancelled'].includes(ride.status)) stopPolling();
        else startPolling();
    }

    function updateDriverMarker(ride) {
        setTimeout(() => zoomBar.refresh(), 0);
        const d = ride.driver;
        const showDriver = d && d.lat !== null && ['accepted', 'picked_up'].includes(ride.status);
        if (!showDriver) {
            if (state.markers.driver) { map.removeLayer(state.markers.driver); state.markers.driver = null; }
            return;
        }
        if (state.markers.driver) {
            moveMarker(state.markers.driver, d.lat, d.lng); // bergerak halus ke posisi baru
        } else {
            state.markers.driver = L.marker([d.lat, d.lng], { icon: icons.bike(), zIndexOffset: 1000 })
                .bindTooltip(escapeHtml(d.name)).addTo(map);
        }
    }

    function renderRidePanel(ride) {
        const canCancel = ['searching', 'accepted'].includes(ride.status);
        const finished = ['completed', 'cancelled'].includes(ride.status);
        const d = ride.driver;

        let middle = '';
        if (ride.status === 'searching') {
            middle = `<div class="searching-anim"><div class="spinner"></div> Mencari driver terdekat…</div>`;
        } else if (d) {
            middle = `
                <div class="driver-card clickable" data-profile-id="${d.id}" role="button" tabindex="0" title="Lihat profil driver">
                    <div class="avatar">🏍️</div>
                    <div class="driver-card-info">
                        <b>${escapeHtml(d.name)}</b> ${ratingBadge(d.rating)}<br>
                        <span class="plate">${escapeHtml(d.vehicle_plate || '-')}</span>
                        ${d.phone ? ` · <a href="tel:${escapeHtml(d.phone)}">${escapeHtml(d.phone)}</a>` : ''}
                    </div>
                    <span class="profile-link">Profil ›</span>
                </div>`;
        }

        $('panel-ride').innerHTML = `
            <div class="ride-box">
                <div class="ride-head">
                    <h2 style="margin:0">Pesanan #${ride.id}</h2>
                    <span class="status-pill status-${ride.status}">${escapeHtml(ride.status_label)}</span>
                </div>
                ${ride.status === 'cancelled' && ride.cancelled_by === 'admin'
                    ? `<div class="login-alert">Pesanan dibatalkan oleh admin${ride.cancel_reason ? ': ' + escapeHtml(ride.cancel_reason) : '.'}</div>` : ''}
                ${progressSteps(ride.status)}
                ${etaMode(ride) ? `<div id="eta-slot">${etaHtml(state.eta && state.eta.mode === etaMode(ride) ? state.eta.text : null, etaMode(ride))}</div>` : ''}
                ${middle}
                <div class="route-lines">
                    <div><span class="dot pickup"></span><span>${escapeHtml(ride.pickup.address || 'Titik jemput')}</span></div>
                    <div><span class="dot dest"></span><span>${escapeHtml(ride.dest.address || 'Tujuan')}</span></div>
                </div>
                <div class="quote" style="margin:0">
                    <div><small>Jarak</small><br><b>${ride.distance_km.toLocaleString('id-ID')} km</b></div>
                    <div style="text-align:right"><small>Bayar tunai</small><br><span class="price">${ride.price_label}</span></div>
                </div>
                ${ride.status === 'completed' && d ? ratingSection(ride) : ''}
                ${canCancel ? `<button type="button" class="btn btn-danger btn-block" id="btn-cancel">Batalkan pesanan</button>` : ''}
                ${finished ? `<button type="button" class="btn btn-primary btn-block" id="btn-new">Pesan lagi</button>` : ''}
            </div>`;

        if (canCancel) $('btn-cancel').addEventListener('click', cancelRide);
        if (finished) $('btn-new').addEventListener('click', resetOrder);
        if (ride.can_rate) bindRatingForm();
    }

    // ---------- Waktu tiba (ETA) langsung ----------
    function etaMode(ride) {
        if (!ride || !ride.driver || ride.driver.lat === null) return null;
        return ride.status === 'accepted' ? 'pickup' : ride.status === 'picked_up' ? 'dest' : null;
    }

    async function updateEta(ride) {
        const mode = etaMode(ride);
        if (!mode) { liveLeg.clear(); state.eta = null; return; }
        liveLeg.setColor(mode === 'pickup' ? '#2f6fdf' : '#0b8a4a');
        const from = { lat: ride.driver.lat, lng: ride.driver.lng };
        const to = mode === 'pickup' ? ride.pickup : ride.dest;
        const eta = await liveLeg.update(from, to);
        if (!state.ride || state.ride.id !== ride.id || etaMode(state.ride) !== mode) return; // sudah berubah
        const prev = state.eta;
        state.eta = { mode, text: etaText(eta, mode) };
        const slot = document.getElementById('eta-slot');
        if (slot) slot.innerHTML = etaHtml(state.eta.text, mode);
        if (mode === 'pickup' && eta && eta.arrived && !(prev && prev.text && prev.text.minutes === undefined)) {
            toast('Driver sudah sampai di titik jemput! 📍');
        }
        zoomBar.refresh();
    }

    /** Penanda tahapan pesanan. */
    function progressSteps(status) {
        if (status === 'cancelled') return '';
        const steps = [['searching', 'Cari driver'], ['accepted', 'Dijemput'], ['picked_up', 'Diantar'], ['completed', 'Selesai']];
        const at = steps.findIndex(([k]) => k === status);
        return `<ol class="steps" aria-label="Tahapan pesanan">${steps.map(([, label], i) =>
            `<li class="${i < at ? 'done' : ''} ${i === at ? 'now' : ''}"${i === at ? ' aria-current="step"' : ''}><span></span>${label}</li>`
        ).join('')}</ol>`;
    }

    // ---------- Rating & ulasan ----------
    function ratingBadge(r) {
        if (!r || !r.count) return '<span class="rating-badge new">Driver baru</span>';
        return `<span class="rating-badge" title="${r.count} penilaian">★ ${r.avg.toLocaleString('id-ID', { minimumFractionDigits: 1 })}</span>`;
    }

    function ratingSection(ride) {
        if (ride.rating) {
            return `
                <div class="rate-box done">
                    <small>Penilaianmu</small>
                    <div class="stars-static" aria-label="${ride.rating} dari 5 bintang">${'★'.repeat(ride.rating)}<span class="off">${'★'.repeat(5 - ride.rating)}</span></div>
                    ${ride.review ? `<p class="review-text">“${escapeHtml(ride.review)}”</p>` : ''}
                </div>`;
        }
        if (!ride.can_rate) return '';
        return `
            <form class="rate-box" id="rate-form">
                <b>Bagaimana perjalananmu bersama ${escapeHtml(ride.driver.name.split(' ')[0])}?</b>
                <div class="star-input" role="radiogroup" aria-label="Rating driver">
                    ${[1, 2, 3, 4, 5].map(n => `<button type="button" class="star" data-value="${n}" role="radio" aria-checked="false" aria-label="${n} bintang">★</button>`).join('')}
                </div>
                <small class="muted" id="rate-label">Ketuk bintang untuk memberi nilai</small>
                <textarea id="rate-review" rows="2" maxlength="500" placeholder="Tulis ulasan (opsional)"></textarea>
                <button type="submit" class="btn btn-primary btn-block" id="btn-rate" disabled>Kirim penilaian</button>
            </form>`;
    }

    const RATING_LABELS = ['', 'Buruk sekali', 'Kurang', 'Cukup', 'Bagus', 'Luar biasa!'];

    function bindRatingForm() {
        const form = $('rate-form');
        if (!form) return;
        let value = 0;
        const stars = form.querySelectorAll('.star');
        const paint = (n) => stars.forEach(s => s.classList.toggle('on', Number(s.dataset.value) <= n));

        stars.forEach(star => {
            const n = Number(star.dataset.value);
            star.addEventListener('mouseenter', () => paint(n));
            star.addEventListener('mouseleave', () => paint(value));
            star.addEventListener('click', () => {
                value = n;
                paint(n);
                stars.forEach(s => s.setAttribute('aria-checked', String(Number(s.dataset.value) === n)));
                $('rate-label').textContent = RATING_LABELS[n];
                $('btn-rate').disabled = false;
            });
        });

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!value) return;
            const btn = $('btn-rate');
            btn.disabled = true;
            btn.textContent = 'Mengirim…';
            try {
                const res = await api(cfg.urls.rate.replace('__ID__', state.ride.id), 'POST', {
                    rating: value,
                    review: $('rate-review').value.trim() || null,
                });
                state.ride = res.ride;
                renderRidePanel(res.ride);
                toast('Terima kasih atas penilaianmu! ⭐');
            } catch (err) {
                toast(err.message, true);
                btn.disabled = false;
                btn.textContent = 'Kirim penilaian';
            }
        });
    }

    async function cancelRide() {
        if (!confirm('Yakin mau membatalkan pesanan ini?')) return;
        const btn = $('btn-cancel');
        btn.disabled = true;
        try {
            const res = await api(cfg.urls.cancel.replace('__ID__', state.ride.id), 'POST');
            showRide(res.ride);
        } catch (e) {
            toast(e.message, true);
            btn.disabled = false;
            poll();
        }
    }

    function resetOrder() {
        stopPolling();
        state.ride = null;
        state.eta = null;
        liveLeg.clear();
        ['pickup', 'dest', 'driver'].forEach(k => {
            if (state.markers[k]) { map.removeLayer(state.markers[k]); state.markers[k] = null; }
        });
        state.pickup = state.dest = null;
        drawLine();
        $('pickup-text').value = '';
        $('dest-text').value = '';
        hideSuggestions();
        $('quote').hidden = true;
        $('btn-order').disabled = true;
        $('panel-ride').hidden = true;
        $('panel-order').hidden = false;
        setTarget('pickup');
    }

    // ---------- Polling tiap 3 detik ----------
    function startPolling() {
        if (!state.pollTimer) state.pollTimer = setInterval(poll, POLL_MS);
    }
    function stopPolling() {
        clearInterval(state.pollTimer);
        state.pollTimer = null;
    }
    async function poll() {
        if (!state.ride || document.hidden) return;
        try {
            const res = await api(cfg.urls.current + '?last_id=' + state.ride.id);
            if (res.ride) showRide(res.ride);
        } catch (e) { /* coba lagi di putaran berikutnya */ }
    }

    // ---------- Mulai ----------
    if (cfg.activeRide) {
        showRide(cfg.activeRide);
    } else {
        // Dari Beranda: tujuan terakhir sudah dipilih, atau langsung fokus ke kolom tujuan
        if (cfg.prefillDest) setPoint('dest', cfg.prefillDest.lat, cfg.prefillDest.lng, cfg.prefillDest.address);
        if (cfg.focusDest) setTimeout(() => { const el = $('dest-text'); if (el) el.focus(); }, 300);
    }
    if (!cfg.activeRide && navigator.geolocation) {
        // Coba langsung pakai lokasi saat ini sebagai titik jemput
        navigator.geolocation.getCurrentPosition(
            (p) => { if (!state.pickup && !state.ride) setPoint('pickup', p.coords.latitude, p.coords.longitude); },
            () => {},
            { timeout: 8000 }
        );
    }
})();
