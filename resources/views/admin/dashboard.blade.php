@extends('layouts.app')

@section('title', 'Dasbor admin')
@section('main_class', 'admin-container')

@php
    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $maxTrips = max(1, collect($chart)->max('trips'));
    $sumTrips = collect($chart)->sum('trips');
    $sumRevenue = collect($chart)->sum('revenue');
@endphp

@section('content')
<div class="admin-head">
    <div>
        <h1>Dasbor admin</h1>
        <p class="muted">{{ now()->translatedFormat('l, d F Y') }} · data diperbarui saat halaman dibuka</p>
    </div>
</div>

@if ($stats['drivers_pending'] > 0)
    <a href="{{ route('admin.users', ['role' => 'driver', 'status' => 'pending']) }}" class="admin-alert">
        <span class="admin-alert-ico">🛂</span>
        <span><b>{{ $stats['drivers_pending'] }} driver menunggu verifikasi.</b> Mereka belum bisa menerima pesanan sampai kamu setujui.</span>
        <span class="admin-alert-cta">Periksa ›</span>
    </a>
@endif

<div class="kpi-grid">
    <div class="kpi"><small>Pendapatan hari ini</small><b>{{ $rp($stats['revenue_today']) }}</b><span>{{ $stats['completed_today'] }} perjalanan · komisi {{ $rp($stats['commission_today']) }}</span></div>
    <div class="kpi"><small>Pendapatan bulan ini</small><b>{{ $rp($stats['revenue_month']) }}</b><span>{{ now()->translatedFormat('F Y') }} · komisi {{ $rp($stats['commission_month']) }}</span></div>
    <div class="kpi"><small>Pesanan hari ini</small><b>{{ $stats['rides_today'] }}</b><span>{{ $stats['cancelled_today'] }} dibatalkan</span></div>
    <div class="kpi kpi-live"><small>Sedang berjalan</small><b>{{ $stats['rides_active'] }}</b><span>pesanan aktif sekarang</span></div>
    <div class="kpi"><small>Driver online</small><b>{{ $stats['drivers_online'] }}</b><span>dari {{ $stats['drivers'] }} driver aktif</span></div>
    <div class="kpi"><small>Penumpang</small><b>{{ $stats['passengers'] }}</b><span>akun terdaftar</span></div>
</div>

<div class="admin-grid">
    <section class="card-block">
        <div class="block-head">
            <h2>Perjalanan selesai, 14 hari terakhir</h2>
            <span class="muted">{{ $sumTrips }} perjalanan · {{ $rp($sumRevenue) }}</span>
        </div>
        <div class="bar-chart" role="img" aria-label="Grafik perjalanan selesai 14 hari terakhir">
            @foreach ($chart as $d)
                <div class="bar-col" title="{{ $d['label'] }}: {{ $d['trips'] }} perjalanan · {{ $rp($d['revenue']) }}">
                    <div class="bar-track">
                        <span class="bar-val">{{ $d['trips'] ?: '' }}</span>
                        <div class="bar-fill {{ $loop->last ? 'today' : '' }}" style="height: {{ max(2, round($d['trips'] / $maxTrips * 100)) }}%"></div>
                    </div>
                    <span class="bar-label">{{ $loop->last ? 'Ini' : \Illuminate\Support\Carbon::parse($d['date'])->format('d') }}</span>
                </div>
            @endforeach
        </div>
        <div class="bar-month">{{ \Illuminate\Support\Carbon::parse($chart[0]['date'])->translatedFormat('d M') }} – hari ini · arahkan kursor ke batang untuk detail</div>
    </section>

    <section class="card-block">
        <div class="block-head">
            <h2>Peta langsung</h2>
            <span class="map-legend">
                <i class="legend-dot legend-free"></i> Driver kosong
                <i class="legend-dot legend-busy"></i> Driver bertugas
                <i class="legend-dot legend-ride"></i> Titik jemput
            </span>
        </div>
        <div id="admin-map" class="admin-map"></div>
        <small class="muted" id="live-info">Memuat…</small>
    </section>
</div>

<div class="admin-grid">
    <section class="card-block">
        <div class="block-head">
            <h2>Driver menunggu verifikasi</h2>
            <a href="{{ route('admin.users', ['role' => 'driver', 'status' => 'pending']) }}">Lihat semua ›</a>
        </div>
        @forelse ($pendingDrivers as $d)
            <div class="pending-row">
                <span class="profile-avatar sm">{{ $d->initials() }}</span>
                <div class="pending-info">
                    <a href="{{ route('admin.users.show', $d) }}"><b>{{ $d->name }}</b></a>
                    <small class="muted"><span class="plate">{{ $d->vehicle_plate }}</span> · {{ $d->phone }} · daftar {{ $d->created_at->diffForHumans() }}</small>
                </div>
                <form method="POST" action="{{ route('admin.users.status', $d) }}">
                    @csrf
                    <input type="hidden" name="action" value="approve">
                    <button class="btn btn-sm btn-primary">Setujui</button>
                </form>
            </div>
        @empty
            <p class="muted empty-note">Tidak ada. Semua driver sudah diverifikasi 👍</p>
        @endforelse
    </section>

    <section class="card-block">
        <div class="block-head">
            <h2>Pesanan terbaru</h2>
            <a href="{{ route('admin.rides') }}">Lihat semua ›</a>
        </div>
        <div class="table-wrap">
            <table class="admin-table compact">
                <tbody>
                    @forelse ($recentRides as $r)
                        <tr onclick="location.href='{{ route('admin.rides.show', $r) }}'" class="clickable-row">
                            <td><a href="{{ route('admin.rides.show', $r) }}">#{{ $r->id }}</a><br><small class="muted">{{ $r->created_at->diffForHumans() }}</small></td>
                            <td>{{ $r->passenger?->name ?? '-' }}<br><small class="muted">{{ $r->driver?->name ?? 'belum ada driver' }}</small></td>
                            <td class="num">{{ $rp($r->price) }}</td>
                            <td>@include('admin.partials.ride-status', ['ride' => $r])</td>
                        </tr>
                    @empty
                        <tr><td class="muted">Belum ada pesanan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const { createMap, icons, escapeHtml, api } = window.Ojekin;
    const liveUrl = @json(route('admin.live'));
    const map = createMap('admin-map', undefined, 12);
    const layer = L.layerGroup().addTo(map);
    let fitted = false;

    const dot = (color) => L.divIcon({
        className: '',
        html: `<span class="admin-dot" style="background:${color}"></span>`,
        iconSize: [16, 16], iconAnchor: [8, 8],
    });

    function draw(data) {
        layer.clearLayers();
        const pts = [];
        data.rides.forEach(r => {
            pts.push([r.pickup.lat, r.pickup.lng]);
            L.marker([r.pickup.lat, r.pickup.lng], { icon: icons.pickup() })
                .bindPopup(`<b>Pesanan #${r.id}</b><br>${escapeHtml(r.status_label)}<br>${escapeHtml(r.passenger || '')}<br><a href="${r.url}">Lihat detail ›</a>`)
                .addTo(layer);
        });
        data.drivers.forEach(d => {
            pts.push([d.lat, d.lng]);
            L.marker([d.lat, d.lng], { icon: dot(d.busy ? '#2f6fdf' : '#0b8a4a'), zIndexOffset: 500 })
                .bindPopup(`<b>${escapeHtml(d.name)}</b><br>${escapeHtml(d.plate || '')}<br>${d.busy ? 'Sedang bertugas' : 'Menunggu pesanan'}<br><small>Lokasi ${escapeHtml(d.seen || '-')}</small>`)
                .addTo(layer);
        });
        document.getElementById('live-info').textContent =
            `${data.drivers.length} driver online · ${data.rides.length} pesanan berjalan · diperbarui ${new Date().toLocaleTimeString('id-ID')}`;
        if (!fitted && pts.length) {
            fitted = true;
            pts.length === 1 ? map.setView(pts[0], 14) : map.fitBounds(pts, { padding: [30, 30], maxZoom: 15 });
        }
    }

    draw(@json($live));
    setInterval(() => api(liveUrl).then(draw).catch(() => {}), 10000);
})();
</script>
@endpush
