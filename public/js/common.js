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
        el.textContent = message;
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

    return { api, toast, rupiah, escapeHtml, createMap, icons, reverseGeocode, moveMarker, fitOptions };
})();
