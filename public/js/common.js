/* Fungsi bantu yang dipakai halaman penumpang & driver. */
window.Ojekin = (function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    /** Panggil server (JSON). Melempar Error berisi pesan dari server kalau gagal. */
    async function api(url, method = 'GET', body = null) {
        const opts = {
            method,
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin',
        };
        if (body) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        const res = await fetch(url, opts);
        if (res.status === 401 || res.status === 419) {
            window.location.href = '/login';
            throw new Error('Sesi habis, silakan masuk lagi.');
        }
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const firstError = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(firstError || data.message || 'Terjadi kesalahan.');
        }
        return data;
    }

    let toastTimer;
    function toast(message, isError = false) {
        const el = document.getElementById('toast');
        const text = String(message ?? '').trim();
        el.textContent = text || (isError ? 'Terjadi kesalahan. Coba lagi sebentar.' : 'Berhasil.');
        el.classList.toggle('error', isError);
        el.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { el.hidden = true; }, 3500);
    }

    function rupiah(n) {
        return 'Rp ' + Number(n).toLocaleString('id-ID');
    }

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    /** Peta dasar OpenStreetMap. Default: Jakarta. */
    function createMap(elId, center = [-6.2, 106.8166], zoom = 13) {
        const map = L.map(elId, { zoomControl: false }).setView(center, zoom);
        L.control.zoom({ position: 'bottomright' }).addTo(map);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }).addTo(map);
        return map;
    }

    const icons = {
        pickup: () => L.divIcon({ className: '', html: '<div class="pin pickup"></div>', iconSize: [26, 26], iconAnchor: [13, 26] }),
        dest: () => L.divIcon({ className: '', html: '<div class="pin dest"></div>', iconSize: [26, 26], iconAnchor: [13, 26] }),
        bike: (offline = false) => L.divIcon({
            className: '',
            html: `<div class="bike ${offline ? 'offline' : ''}">🏍️</div>`,
            iconSize: [36, 36], iconAnchor: [18, 18],
        }),
    };

    /**
     * Ubah koordinat jadi nama jalan (OpenStreetMap Nominatim).
     * Kalau gagal, pakai teks koordinat saja.
     */
    async function reverseGeocode(lat, lng) {
        const fallback = `${lat.toFixed(5)}, ${lng.toFixed(5)}`;
        try {
            const url = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=17&accept-language=id&lat=${lat}&lon=${lng}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return fallback;
            const data = await res.json();
            if (!data.display_name) return fallback;
            return data.display_name.split(',').slice(0, 3).join(',').trim();
        } catch (e) {
            return fallback;
        }
    }

    /** Geser marker pelan-pelan ke posisi baru (supaya terlihat "berjalan"). */
    function moveMarker(marker, lat, lng, ms = 1000) {
        const from = marker.getLatLng();
        if (marker._anim) cancelAnimationFrame(marker._anim);
        const start = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - start) / ms);
            marker.setLatLng([from.lat + (lat - from.lat) * t, from.lng + (lng - from.lng) * t]);
            if (t < 1) marker._anim = requestAnimationFrame(step);
        };
        marker._anim = requestAnimationFrame(step);
    }

    /** Padding untuk fitBounds supaya titik tidak tertutup panel (.sheet). */
    function fitOptions() {
        const sheet = document.querySelector('.sheet');
        const h = sheet ? sheet.offsetHeight : 0;
        const w = sheet ? sheet.offsetWidth : 0;
        return window.innerWidth >= 820
            ? { paddingTopLeft: [w + 50, 50], paddingBottomRight: [50, 50], maxZoom: 16 }
            : { paddingTopLeft: [30, 50], paddingBottomRight: [30, h + 30], maxZoom: 16 };
    }

    /**
     * Garis rute di peta. Langsung tampil garis lurus putus-putus, lalu diganti
     * rute jalan sebenarnya begitu server (OSRM) menjawab.
     */
    const routeUrl = (document.querySelector('meta[name="route-url"]') || {}).content;
    const osrmUrl = (document.querySelector('meta[name="osrm-url"]') || {}).content;
    const routeCache = new Map();

    /**
     * Cadangan: kalau server gagal menghubungi OSRM (mis. masalah sertifikat SSL
     * PHP di Windows), browser mengambil garis rutenya langsung. Hanya untuk
     * gambar di peta, harga tetap dihitung server.
     */
    async function fetchOsrmDirect(a, b) {
        if (!osrmUrl) return null;
        const url = `${osrmUrl}/${a.lng},${a.lat};${b.lng},${b.lat}?overview=full&geometries=geojson&alternatives=false&steps=false`;
        const ctrl = new AbortController();
        const timer = setTimeout(() => ctrl.abort(), 8000);
        try {
            const res = await fetch(url, { signal: ctrl.signal });
            const data = await res.json();
            const r = data.code === 'Ok' && data.routes && data.routes[0];
            if (!r) return null;
            return {
                distance_km: Math.round(r.distance / 10) / 100,
                duration_min: Math.max(1, Math.round(r.duration / 60)),
                coords: r.geometry.coordinates.map(([lng, lat]) => [lat, lng]),
                from_browser: true,
            };
        } catch (e) {
            return null;
        } finally {
            clearTimeout(timer);
        }
    }

    /** Ambil rute a -> b: lewat server dulu, kalau gagal langsung dari browser. */
    async function fetchRoute(a, b) {
        let found = null;
        if (routeUrl) {
            try {
                const q = new URLSearchParams({ from_lat: a.lat, from_lng: a.lng, to_lat: b.lat, to_lng: b.lng });
                found = (await api(routeUrl + '?' + q)).route;
            } catch (e) { /* lanjut ke cadangan */ }
        }
        return found || await fetchOsrmDirect(a, b);
    }

    /** Jarak garis lurus (km). */
    function distKm(a, b) {
        const R = 6371, rad = Math.PI / 180;
        const dLat = (b.lat - a.lat) * rad, dLng = (b.lng - a.lng) * rad;
        const h = Math.sin(dLat / 2) ** 2 + Math.cos(a.lat * rad) * Math.cos(b.lat * rad) * Math.sin(dLng / 2) ** 2;
        return 2 * R * Math.asin(Math.sqrt(h));
    }

    /**
     * Sisa perjalanan secara langsung: dari posisi motor sekarang ke target
     * (titik jemput atau tujuan). Menggambar sisa rute dan menghitung
     * jarak & waktu tersisa.
     *
     * Rute diambil ulang hanya bila target berubah, driver keluar jalur (>200 m),
     * atau sudah lewat 60 detik. Di antara itu, sisa jarak dihitung dari posisi
     * motor yang diproyeksikan ke garis rute, jadi tidak membebani OSRM.
     */
    function createLiveLeg(map, color = '#2f6fdf') {
        const group = L.layerGroup().addTo(map);
        let leg = null, targetKey = null, fetchedAt = 0, fetching = null, lastBounds = null;

        function setColor(c) { color = c; }

        async function refetch(from, to) {
            const r = await fetchRoute(from, to);
            if (r && r.coords && r.coords.length > 1) {
                leg = { coords: r.coords, kmPerMin: Math.max(0.15, r.distance_km / Math.max(1, r.duration_min)), estimate: false };
            } else {
                leg = { coords: [[from.lat, from.lng], [to.lat, to.lng]], kmPerMin: 25 / 60, estimate: true };
            }
            fetchedAt = Date.now();
        }

        /** Titik rute terdekat dengan motor + jarak tersisa dari situ ke akhir rute. */
        function remainingFrom(from) {
            const pts = leg.coords.map(([lat, lng]) => ({ lat, lng }));
            let best = 0, bestD = Infinity;
            pts.forEach((p, i) => { const d = distKm(from, p); if (d < bestD) { bestD = d; best = i; } });
            // Kalau titik berikutnya lebih dekat ke tujuan daripada motor ke titik terdekat, mulai dari titik berikutnya
            if (best < pts.length - 1 && distKm(from, pts[best + 1]) < distKm(pts[best], pts[best + 1])) best++;
            let km = distKm(from, pts[best]);
            for (let i = best; i < pts.length - 1; i++) km += distKm(pts[i], pts[i + 1]);
            if (leg.estimate) km *= 1.3; // garis lurus -> perkiraan jarak jalan
            return { km, offRoute: bestD, rest: leg.coords.slice(best) };
        }

        function paint(from, rest) {
            group.clearLayers();
            const coords = [[from.lat, from.lng], ...rest];
            L.polyline(coords, { color: '#ffffff', weight: 9, opacity: .95, lineJoin: 'round', interactive: false }).addTo(group);
            L.polyline(coords, {
                color, weight: 5, opacity: .95, lineJoin: 'round', interactive: false,
                dashArray: leg.estimate ? '8 8' : null,
            }).addTo(group);
            lastBounds = L.latLngBounds(coords);
        }

        /**
         * from: posisi motor, to: target. Mengembalikan
         * { km, minutes, arrived, estimate } atau null.
         */
        async function update(from, to) {
            if (!from || !to || from.lat == null || to.lat == null) { clear(); return null; }
            const tk = `${Number(to.lat).toFixed(5)},${Number(to.lng).toFixed(5)}`;
            let need = !leg || tk !== targetKey || Date.now() - fetchedAt > 60000;
            if (!need && leg && remainingFrom(from).offRoute > 0.2) need = true;

            if (need) {
                if (!fetching) {
                    targetKey = tk;
                    fetching = refetch(from, to).finally(() => { fetching = null; });
                }
                await fetching;
            }
            if (!leg) return null;

            const r = remainingFrom(from);
            paint(from, r.rest);
            const arrived = distKm(from, to) < 0.06;
            return {
                km: arrived ? 0 : r.km,
                minutes: arrived ? 0 : Math.max(1, Math.round(r.km / leg.kmPerMin)),
                arrived,
                estimate: leg.estimate,
            };
        }

        function clear() { group.clearLayers(); leg = null; targetKey = null; lastBounds = null; }

        return { update, clear, setColor, bounds: () => lastBounds };
    }

    /** Teks ETA siap tampil. mode: 'pickup' | 'dest'. */
    function etaText(eta, mode) {
        if (!eta) return null;
        if (eta.arrived) {
            return mode === 'pickup'
                ? { title: 'Driver sudah sampai di titik jemput', sub: 'Silakan temui driver-mu 👋' }
                : { title: 'Sudah sampai di tujuan', sub: 'Menunggu driver menyelesaikan perjalanan' };
        }
        const at = new Date(Date.now() + eta.minutes * 60000).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        const km = eta.km < 1 ? `${Math.round(eta.km * 1000)} m` : `${eta.km.toLocaleString('id-ID', { maximumFractionDigits: 1 })} km`;
        return {
            minutes: eta.minutes,
            title: mode === 'pickup' ? `Driver tiba ± ${eta.minutes} menit lagi` : `Sampai tujuan ± ${eta.minutes} menit lagi`,
            sub: `${km} lagi · perkiraan ${mode === 'pickup' ? 'dijemput' : 'tiba'} pukul ${at}${eta.estimate ? ' (perkiraan kasar)' : ''}`,
        };
    }

    /** HTML kotak ETA. */
    function etaHtml(t, mode) {
        if (!t) return `<div class="eta-box ${mode} loading"><div class="spinner"></div><div><b>Menghitung waktu tiba…</b></div></div>`;
        return `
            <div class="eta-box ${mode} ${t.minutes === undefined ? 'arrived' : ''}">
                <div class="eta-min">${t.minutes === undefined ? (mode === 'pickup' ? '📍' : '🏁') : `<b>${t.minutes}</b><small>mnt</small>`}</div>
                <div><b>${escapeHtml(t.title)}</b><small>${escapeHtml(t.sub)}</small></div>
            </div>`;
    }

    function createRouteLine(map) {
        const group = L.layerGroup().addTo(map);
        let key = null, seq = 0, bounds = null, info = null;

        function paint(coords, road) {
            group.clearLayers();
            if (road) {
                L.polyline(coords, { color: '#ffffff', weight: 9, opacity: .95, lineJoin: 'round', interactive: false }).addTo(group);
                L.polyline(coords, { color: '#0b8a4a', weight: 5, opacity: .95, lineJoin: 'round', interactive: false }).addTo(group);
            } else {
                L.polyline(coords, { color: '#0b8a4a', weight: 4, dashArray: '8 8', opacity: .7, interactive: false }).addTo(group);
            }
            bounds = L.latLngBounds(coords);
        }

        /** a, b: {lat, lng}. route: hasil server ({coords,...}) bila sudah ada. */
        async function show(a, b, route = null) {
            const k = [a.lat, a.lng, b.lat, b.lng].map(v => Number(v).toFixed(5)).join(',');
            if (route && route.coords) {
                key = k; seq++; info = route; routeCache.set(k, route);
                paint(route.coords, true);
                return route;
            }
            if (k === key) return info;
            key = k; info = null;
            const my = ++seq;

            const cached = routeCache.get(k);
            if (cached) { info = cached; paint(cached.coords, true); return cached; }

            paint([[a.lat, a.lng], [b.lat, b.lng]], false);

            const found = await fetchRoute(a, b);
            if (my !== seq || !found) return null; // tetap garis lurus

            routeCache.set(k, found);
            info = found;
            paint(found.coords, true);
            return found;
        }

        function clear() { group.clearLayers(); key = null; info = null; bounds = null; seq++; }

        return { show, clear, bounds: () => bounds, info: () => info };
    }

    /**
     * Tombol zoom cepat ke titik-titik di peta.
     * targets: { pickup: () => LatLng|null, dest: ..., driver: ..., route: () => LatLngBounds|null }
     */
    function bindZoomBar(map, el, targets) {
        el.querySelectorAll('[data-zoom]').forEach(btn => {
            btn.addEventListener('click', () => {
                const kind = btn.dataset.zoom;
                const t = targets[kind] && targets[kind]();
                if (!t) return toast('Titik ini belum ada di peta.', true);
                // Pakai padding panel supaya titik tidak tertutup panel pesanan.
                const bounds = t instanceof L.LatLngBounds ? t : L.latLngBounds([t, t]);
                map.flyToBounds(bounds, { ...fitOptions(), maxZoom: t instanceof L.LatLngBounds ? 16 : 17, duration: .6 });
            });
        });
        return {
            /** Tampilkan hanya tombol yang titiknya ada. */
            refresh() {
                let any = false;
                el.querySelectorAll('[data-zoom]').forEach(btn => {
                    const has = !!(targets[btn.dataset.zoom] && targets[btn.dataset.zoom]());
                    btn.hidden = !has;
                    any = any || has;
                });
                el.hidden = !any;
            },
        };
    }

    // ---------- Jendela profil pengguna lain ----------
    const profileUrl = (document.querySelector('meta[name="profile-url"]') || {}).content;
    let profileDialog = null;

    function starText(n) {
        const r = Math.round(n || 0);
        return `${'★'.repeat(r)}<span class="off">${'★'.repeat(5 - r)}</span>`;
    }

    function profileHtml(p) {
        const stats = p.role === 'driver'
            ? [
                ['Rating', p.rating.count ? `<span class="star-ico">★</span> ${p.rating.avg.toLocaleString('id-ID', { minimumFractionDigits: 1 })}` : '–'],
                ['Perjalanan', p.completed_trips],
                ['Penilaian', p.rating.count],
            ]
            : [
                ['Perjalanan', p.completed_trips],
                ['Rating diberikan', p.ratings_given],
                ['Dibatalkan', p.cancelled_trips],
            ];

        let reviews = '';
        if (p.role === 'driver') {
            const total = Math.max(1, Object.values(p.rating_breakdown).reduce((a, b) => a + b, 0));
            reviews = p.rating.count ? `
                <div class="rating-bars">${[5, 4, 3, 2, 1].map(s => `
                    <div class="bar-row"><span>${s}★</span><div class="bar"><i style="width:${Math.round(p.rating_breakdown[s] / total * 100)}%"></i></div><span>${p.rating_breakdown[s]}</span></div>`).join('')}
                </div>
                <h3>Ulasan terbaru</h3>
                <ul class="review-list">${p.reviews.map(r => `
                    <li>
                        <div class="review-head"><b>${escapeHtml(r.by)}</b><span class="stars-static sm">${starText(r.rating)}</span><small class="muted">${escapeHtml(r.date || '')}</small></div>
                        ${r.review ? `<p class="review-text">“${escapeHtml(r.review)}”</p>` : ''}
                    </li>`).join('')}
                </ul>` : '<p class="muted center">Driver ini belum punya ulasan.</p>';
        }

        return `
            <div class="profile-hero compact">
                <div class="profile-avatar lg">${escapeHtml(p.initials)}</div>
                <div class="profile-id">
                    <h2>${escapeHtml(p.name)}</h2>
                    <div class="profile-tags">
                        <span class="role-tag ${p.role}">${p.role === 'driver' ? '🏍️ Driver' : '🧍 Penumpang'}</span>
                        ${p.vehicle_plate ? `<span class="plate">${escapeHtml(p.vehicle_plate)}</span>` : ''}
                    </div>
                    <small>Bergabung sejak ${escapeHtml(p.member_since || '-')}</small>
                </div>
            </div>
            <div class="mini-stats">${stats.map(([k, v]) => `<div><b>${String(v).startsWith('<span') ? v : escapeHtml(String(v))}</b><small>${k}</small></div>`).join('')}</div>
            ${reviews}`;
    }

    async function showProfile(userId) {
        if (!profileUrl || !userId) return;
        if (!profileDialog) {
            profileDialog = document.createElement('dialog');
            profileDialog.className = 'profile-dialog';
            profileDialog.innerHTML = `
                <button type="button" class="dialog-close" aria-label="Tutup">✕</button>
                <div class="dialog-body"></div>`;
            document.body.appendChild(profileDialog);
            profileDialog.querySelector('.dialog-close').addEventListener('click', () => profileDialog.close());
            // Klik di luar kotak = tutup
            profileDialog.addEventListener('click', (e) => { if (e.target === profileDialog) profileDialog.close(); });
        }
        const body = profileDialog.querySelector('.dialog-body');
        body.innerHTML = '<div class="searching-anim"><div class="spinner"></div> Memuat profil…</div>';
        profileDialog.showModal();
        try {
            const res = await api(profileUrl.replace('__ID__', userId));
            body.innerHTML = profileHtml(res.profile);
        } catch (e) {
            body.innerHTML = `<p class="muted center">${escapeHtml(e.message || 'Profil tidak bisa dimuat.')}</p>`;
        }
    }

    // Semua elemen [data-profile-id] membuka profil saat diklik
    document.addEventListener('click', (e) => {
        const el = e.target.closest('[data-profile-id]');
        if (!el || e.target.closest('a[href^="tel:"]')) return;
        e.preventDefault();
        showProfile(el.dataset.profileId);
    });

    document.addEventListener('keydown', (e) => {
        const el = e.target.closest && e.target.closest('[data-profile-id][role="button"]');
        if (el && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); showProfile(el.dataset.profileId); }
    });

    return { api, toast, rupiah, escapeHtml, createMap, icons, reverseGeocode, moveMarker, fitOptions, createRouteLine, bindZoomBar, showProfile, createLiveLeg, etaText, etaHtml, distKm, fetchRoute };
})();
