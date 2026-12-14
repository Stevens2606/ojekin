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

    <label class="sim-toggle">
        <input type="checkbox" id="sim-switch">
        Mode simulasi (geser posisi dengan klik peta, untuk tes di laptop)
    </label>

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
            status: @json(route('driver.status')),
            location: @json(route('driver.location')),
            feed: @json(route('driver.feed')),
            accept: @json(url('/driver/pesanan/__ID__/terima')),
            pickup: @json(url('/driver/pesanan/__ID__/jemput')),
            complete: @json(url('/driver/pesanan/__ID__/selesai')),
        },
    };
</script>
<script src="{{ asset('js/driver.js') }}?v=7"></script>
@endpush
