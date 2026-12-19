@extends('layouts.app')

@section('title', 'Driver')
@section('main_class', 'map-layout')

@section('content')
<div id="map"></div>
<div class="sim-banner" id="sim-banner" hidden>Mode simulasi: klik peta untuk menggeser posisimu</div>

<div class="map-fab">
    <button type="button" class="fab-btn" id="btn-center" title="Ke posisi saya" aria-label="Ke posisi saya">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3.2" fill="currentColor"/><circle cx="12" cy="12" r="7" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        <span>Posisi saya</span>
    </button>
    @include('partials.zoom-bar')
</div>

<section class="sheet">
    <div class="online-toggle">
        <div>
            <b>{{ $driver['name'] }}</b> · <span class="plate">{{ $driver['vehicle_plate'] ?? '-' }}</span>
            @if ($driver['rating']['count'] > 0)
                <span class="rating-badge" title="{{ $driver['rating']['count'] }} penilaian">★ {{ number_format($driver['rating']['avg'], 1, ',', '.') }}</span>
            @else
                <span class="rating-badge new">Belum ada rating</span>
            @endif
            <br>
            <small class="muted" id="online-text">Offline</small>
        </div>
        <label class="switch" title="Online / offline">
            <input type="checkbox" id="online-switch" {{ $driver['is_online'] ? 'checked' : '' }}>
            <span class="slider"></span>
        </label>
    </div>

    @if (auth()->user()->isPending())
        <div class="verify-banner">
            <b>🛂 Akunmu sedang diverifikasi admin.</b>
            <span>Kamu bisa online dan menerima pesanan setelah disetujui. Coba muat ulang halaman ini nanti.</span>
        </div>
    @endif

    @if (auth()->user()->canSimulate())
        <label class="sim-toggle">
            <input type="checkbox" id="sim-switch">
            Mode simulasi (geser posisi dengan klik peta, untuk tes di laptop)
        </label>
        {{-- Alat bantu simulasi (muncul saat Mode simulasi dicentang) --}}
        <div class="sim-tools" id="sim-tools" hidden>
            <button type="button" class="btn btn-sm" id="sim-jump">📍 Pindah ke dekat pesanan</button>
            <div class="sim-drive" id="sim-drive" hidden>
                <button type="button" class="btn btn-sm btn-primary" id="sim-go">▶ Jalan otomatis</button>
                <label class="sim-speed">Kecepatan
                    <select id="sim-speed">
                        <option value="1">1× (±30 km/jam)</option>
                        <option value="5" selected>5×</option>
                        <option value="10">10×</option>
                        <option value="20">20×</option>
                    </select>
                </label>
            </div>
            <small class="muted" id="sim-status">Klik peta untuk menggeser posisi, atau pakai tombol di atas.</small>
        </div>
    @endif

    <div id="panel-active" hidden></div>

    <div id="panel-nearby">
        <h2>Pesanan terdekat</h2>
        <ul class="order-list" id="order-list"></ul>
        <p class="empty" id="order-empty">Nyalakan status online untuk menerima pesanan.</p>
    </div>
</section>
@endsection

@push('scripts')
<script>
    window.OJEKIN_DRIVER = {
        driver: @json($driver),
        activeRide: @json($activeRide),
        urls: {
            chat: @json(url('/pesanan/__ID__/chat')),
            arrive: @json(url('/driver/pesanan/__ID__/tiba')),
            noShow: @json(url('/driver/pesanan/__ID__/batal')),
            status: @json(route('driver.status')),
            location: @json(route('driver.location')),
            simTarget: @json(auth()->user()->canSimulate() ? route('driver.simulation.target') : null),
            feed: @json(route('driver.feed')),
            accept: @json(url('/driver/pesanan/__ID__/terima')),
            pickup: @json(url('/driver/pesanan/__ID__/jemput')),
            complete: @json(url('/driver/pesanan/__ID__/selesai')),
        },
    };
</script>
<script src="{{ \App\Support\Asset::url('js/driver.js') }}"></script>
@endpush
