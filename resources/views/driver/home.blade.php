@extends('layouts.app')

@section('title', 'Beranda driver')
@section('main_class', 'home-container')

@php
    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $hour = now()->hour;
    $greet = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));
@endphp

@section('content')
<section class="home-hero driver">
    <p class="home-greet">{{ $greet }}, <b>{{ explode(' ', $driver->name)[0] }}</b> 👋</p>
    <div class="status-row">
        <div>
            <h1 id="status-title">{{ $driver->is_online ? 'Kamu sedang online' : 'Kamu sedang offline' }}</h1>
            <span class="status-sub" id="status-sub">{{ $driver->is_online ? 'Pesanan terdekat akan muncul di bawah.' : 'Nyalakan untuk mulai menerima pesanan.' }}</span>
        </div>
        <label class="switch big" title="Online / offline">
            <input type="checkbox" id="online-switch" {{ $driver->is_online ? 'checked' : '' }} @disabled(! $driver->isActive())>
            <span class="slider"></span>
        </label>
    </div>
    <div class="hero-tags">
        <span class="plate">{{ $driver->vehicle_plate ?? '-' }}</span>
        <span class="hero-tag">{{ $rating['count'] ? '★ '.number_format($rating['avg'], 1, ',', '.').' · '.$rating['count'].' penilaian' : 'Belum ada rating' }}</span>
    </div>
</section>

<a href="{{ route('wallet.index') }}" class="wallet-home {{ $balance < 0 ? 'minus' : '' }}">
    <span class="wh-ico">👛</span>
    <div><small>{{ $balance < 0 ? 'Saldo minus: komisi tunai belum disetor' : 'Saldo OjekinPay' }}</small><b>{{ \App\Support\Money::rupiah($balance) }}</b></div>
    <span class="wh-cta">{{ $balance < 0 ? 'Lunasi ›' : 'Lihat ›' }}</span>
</a>

@if ($driver->isPending())
    <div class="verify-banner">
        <b>🛂 Akunmu sedang diverifikasi admin.</b>
        <span>Kamu bisa online dan menerima pesanan setelah disetujui. Coba muat ulang halaman ini nanti.</span>
    </div>
@endif

@if ($activeRide)
    <a href="{{ route('driver.map') }}" class="active-card">
        <div class="active-pulse"></div>
        <div class="active-info">
            <small>Pesanan #{{ $activeRide->id }} sedang berjalan</small>
            <b>{{ $activeRide->statusLabel() }}</b>
            <span>{{ $activeRide->passenger?->name }} · {{ \Illuminate\Support\Str::limit($activeRide->status === 'accepted' ? $activeRide->pickup_address : $activeRide->dest_address, 40) }}</span>
        </div>
        <span class="active-cta">Buka peta ›</span>
    </a>
@endif

<section class="home-section">
    <h2>Hari ini</h2>
    <div class="mini-cards three">
        <div class="mini-card accent"><small>Pendapatan bersih</small><b>{{ $rp($today['earnings']) }}</b></div>
        <div class="mini-card"><small>Perjalanan</small><b>{{ $today['trips'] }}</b></div>
        <div class="mini-card"><small>Jarak</small><b>{{ number_format($today['km'], 1, ',', '.') }} km</b></div>
    </div>
    <p class="muted week-line">Minggu ini: <b>{{ $rp($week['earnings']) }}</b> dari {{ $week['trips'] }} perjalanan</p>
</section>

@unless ($activeRide)
    <section class="home-section">
        <div class="section-head">
            <h2>Pesanan masuk</h2>
            <a href="{{ route('driver.map') }}">Buka peta kerja ›</a>
        </div>
        <ul class="incoming-list" id="incoming-list"></ul>
        <p class="muted home-empty" id="incoming-empty">
            {{ $driver->is_online ? 'Menunggu pesanan dalam radius 10 km…' : 'Nyalakan status online untuk melihat pesanan masuk.' }}
        </p>
    </section>
@endunless

<section class="home-section">
    <div class="section-head">
        <h2>Perjalanan terakhir</h2>
        <a href="{{ route('history') }}">Riwayat ›</a>
    </div>
    @forelse ($recent as $r)
        <div class="place-row static">
            <span class="place-ico">✅</span>
            <span class="place-text">
                <span><b>{{ $r->passenger?->name ?? 'Penumpang' }}</b> · {{ \Illuminate\Support\Str::limit($r->dest_address ?? '-', 36) }}</span>
                <small class="muted">{{ $r->completed_at?->diffForHumans() }}{{ $r->rating ? ' · '.str_repeat('★', $r->rating) : '' }}</small>
            </span>
            <span class="place-go money">+{{ $rp($r->price) }}</span>
        </div>
    @empty
        <p class="muted home-empty">Belum ada perjalanan selesai.</p>
    @endforelse
</section>
@endsection

@push('scripts')
<script>
    window.OJEKIN_DRIVER_HOME = {
        online: @json((bool) $driver->is_online),
        hasActive: @json((bool) $activeRide),
        simulation: @json($driver->canSimulate()),
        urls: {
            status: @json(route('driver.status')),
            location: @json(route('driver.location')),
            feed: @json(route('driver.feed')),
            accept: @json(url('/driver/pesanan/__ID__/terima')),
            map: @json(route('driver.map')),
        },
    };
</script>
<script src="{{ \App\Support\Asset::url('js/driver-home.js') }}"></script>
@endpush
