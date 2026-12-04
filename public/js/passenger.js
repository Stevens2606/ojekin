/* Halaman penumpang: pilih titik di peta, lihat harga, pesan, pantau driver. */
(function () {
    const { api, toast, rupiah, escapeHtml, createMap, icons, reverseGeocode } = window.Ojekin;
    const cfg = window.OJEKIN_PASSENGER;
    const POLL_MS = 3000;

    const map = createMap('map');
    const $ = (id) => document.getElementById(id);

    const state = {
        target: 'pickup',                 // titik yang sedang dipilih: pickup | dest
        pickup: null, dest: null,         // { lat, lng, address }
        markers: { pickup: null, dest: null, driver: null },
        line: null,
        ride: null,                       // pesanan aktif (data dari server)
        pollTimer: null,
        quoteSeq: 0,
    };

    // ---------- Pilih titik ----------
    document.querySelectorAll('.point').forEach(btn => {
        btn.addEventListener('click', () => setTarget(btn.dataset.target));
    });

    function setTarget(t) {
        state.target = t;
        document.querySelectorAll('.point').forEach(b => b.classList.toggle('active', b.dataset.target === t));
        $('hint').textContent = t === 'pickup'
            ? 'Klik peta untuk menaruh titik jemput (atau tekan "Lokasi saya").'
            : 'Klik peta untuk menaruh titik tujuan.';
    }

    map.on('click', (e) => {
        if (state.ride) return; // sedang ada pesanan: peta hanya untuk dilihat
        setPoint(state.target, e.latlng.lat, e.latlng.lng);
    });

    async function setPoint(type, lat, lng) {
        state[type] = { lat, lng, address: null };
        placeMarker(type, lat, lng);
        $(type + '-text').textContent = 'Mencari alamat…';

        // Otomatis pindah ke kotak berikutnya
        if (type === 'pickup' && !state.dest) setTarget('dest');

        drawLine();
        fitPoints();
        requestQuote();

        const address = await reverseGeocode(lat, lng);
        if (state[type] && state[type].lat === lat && state[type].lng === lng) {
            state[type].address = address;
            $(type + '-text').textContent = address;
        }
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

    function drawLine() {
        if (state.line) { map.removeLayer(state.line); state.line = null; }
        if (state.pickup && state.dest) {
            state.line = L.polyline([[state.pickup.lat, state.pickup.lng], [state.dest.lat, state.dest.lng]],
                { color: '#0b8a4a', weight: 4, dashArray: '8 8', opacity: .8 }).addTo(map);
        }
    }

    function fitPoints() {
        const pts = [state.pickup, state.dest].filter(Boolean).map(p => [p.lat, p.lng]);
        if (state.ride && state.ride.driver && state.ride.driver.lat) pts.push([state.ride.driver.lat, state.ride.driver.lng]);
        if (pts.length === 1) map.setView(pts[0], Math.max(map.getZoom(), 15));
        else if (pts.length > 1) map.fitBounds(pts, { padding: [60, 60], maxZoom: 16 });
    }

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
        const d = ride.driver;
        const showDriver = d && d.lat !== null && ['accepted', 'picked_up'].includes(ride.status);
        if (!showDriver) {
            if (state.markers.driver) { map.removeLayer(state.markers.driver); state.markers.driver = null; }
            return;
        }
        if (state.markers.driver) {
            state.markers.driver.setLatLng([d.lat, d.lng]); // CSS transition membuatnya bergerak halus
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
                <div class="driver-card">
                    <div class="avatar">🏍️</div>
                    <div>
                        <b>${escapeHtml(d.name)}</b><br>
                        <span class="plate">${escapeHtml(d.vehicle_plate || '-')}</span>
                        ${d.phone ? ` · <a href="tel:${escapeHtml(d.phone)}">${escapeHtml(d.phone)}</a>` : ''}
                    </div>
                </div>`;
        }

        $('panel-ride').innerHTML = `
            <div class="ride-box">
                <div class="ride-head">
                    <h2 style="margin:0">Pesanan #${ride.id}</h2>
                    <span class="status-pill status-${ride.status}">${escapeHtml(ride.status_label)}</span>
                </div>
                ${middle}
                <div class="route-lines">
                    <div><span class="dot pickup"></span><span>${escapeHtml(ride.pickup.address || 'Titik jemput')}</span></div>
                    <div><span class="dot dest"></span><span>${escapeHtml(ride.dest.address || 'Tujuan')}</span></div>
                </div>
                <div class="quote" style="margin:0">
                    <div><small>Jarak</small><br><b>${ride.distance_km.toLocaleString('id-ID')} km</b></div>
                    <div style="text-align:right"><small>Bayar tunai</small><br><span class="price">${ride.price_label}</span></div>
                </div>
                ${canCancel ? `<button type="button" class="btn btn-danger btn-block" id="btn-cancel">Batalkan pesanan</button>` : ''}
                ${finished ? `<button type="button" class="btn btn-primary btn-block" id="btn-new">Pesan lagi</button>` : ''}
            </div>`;

        if (canCancel) $('btn-cancel').addEventListener('click', cancelRide);
        if (finished) $('btn-new').addEventListener('click', resetOrder);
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
        ['pickup', 'dest', 'driver'].forEach(k => {
            if (state.markers[k]) { map.removeLayer(state.markers[k]); state.markers[k] = null; }
        });
        state.pickup = state.dest = null;
        drawLine();
        $('pickup-text').textContent = 'Klik peta atau pakai GPS';
        $('dest-text').textContent = 'Klik peta untuk memilih';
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
    } else if (navigator.geolocation) {
        // Coba langsung pakai lokasi saat ini sebagai titik jemput
        navigator.geolocation.getCurrentPosition(
            (p) => { if (!state.pickup && !state.ride) setPoint('pickup', p.coords.latitude, p.coords.longitude); },
            () => {},
            { timeout: 8000 }
        );
    }
})();
