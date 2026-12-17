@extends('layouts.app')

@section('title', 'Beranda')
@section('main_class', 'home-container')

@php
    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $hour = now()->hour;
    $greet = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));
    $user = auth()->user();
@endphp

@section('content')
{{-- Sapaan + kotak "Mau ke mana?" --}}
<section class="home-hero">
    <p class="home-greet">{{ $greet }}, <b>{{ explode(' ', $user->name)[0] }}</b> 👋</p>
    <h1>Mau ke mana hari ini?</h1>
    <a href="{{ route('passenger.book', ['fokus' => 'tujuan']) }}" class="where-box">
        <span class="where-dot"></span>
        <span class="where-text">Cari tujuan…</span>
        <span class="where-go">Pesan ›</span>
    </a>
</section>

<a href="{{ route('wallet.index') }}" class="wallet-home">
    <span class="wh-ico">👛</span>
    <div><small>Saldo OjekinPay</small><b>{{ \App\Support\Money::rupiah($balance) }}</b></div>
    <span class="wh-cta">Isi saldo ›</span>
</a>

{{-- Pesanan yang sedang berjalan --}}
@if ($activeRide)
    <a href="{{ route('passenger.book') }}" class="active-card">
        <div class="active-pulse"></div>
        <div class="active-info">
            <small>Pesanan #{{ $activeRide->id }} sedang berjalan</small>
            <b>{{ $activeRide->statusLabel() }}</b>
            <span>{{ $activeRide->driver ? $activeRide->driver->name.' · '.$activeRide->driver->vehicle_plate : 'Menunggu driver menerima pesananmu' }}</span>
        </div>
        <span class="active-cta">Lihat peta ›</span>
    </a>
@endif

{{-- Layanan --}}
<section class="home-section">
    <h2>Layanan</h2>
    <div class="service-grid">
        <a href="{{ route('passenger.book') }}" class="service">
            <span class="service-ico ride">🏍️</span>
            <b>Ride</b>
            <small>Ojek antar-jemput</small>
        </a>
        <div class="service soon" aria-disabled="true">
            <span class="service-ico send">📦</span>
            <b>Send</b>
            <small>Kirim paket</small>
            <span class="soon-tag">Segera</span>
        </div>
        <div class="service soon" aria-disabled="true">
            <span class="service-ico food">🍔</span>
            <b>Food</b>
            <small>Pesan makanan</small>
            <span class="soon-tag">Segera</span>
        </div>
        <a href="{{ route('history') }}" class="service">
            <span class="service-ico history">🧾</span>
            <b>Riwayat</b>
            <small>Perjalananmu</small>
        </a>
    </div>
</section>

{{-- Pengingat rating --}}
@if ($toRate)
    <a href="{{ route('history') }}#ride-{{ $toRate->id }}" class="rate-reminder">
        <span class="rate-ico">⭐</span>
        <span><b>Bagaimana perjalananmu bersama {{ explode(' ', $toRate->driver->name)[0] }}?</b>
            <small>{{ $toRate->completed_at?->diffForHumans() }} · {{ \Illuminate\Support\Str::limit($toRate->dest_address, 40) }}</small></span>
        <span class="rate-cta">Beri rating ›</span>
    </a>
@endif

{{-- Tujuan terakhir --}}
<section class="home-section">
    <div class="section-head">
        <h2>Tujuan terakhir</h2>
        @if ($recentDest->isNotEmpty()) <a href="{{ route('history') }}">Riwayat ›</a> @endif
    </div>
    @forelse ($recentDest as $d)
        <a class="place-row" href="{{ route('passenger.book', ['tujuan_lat' => $d->dest_lat, 'tujuan_lng' => $d->dest_lng, 'tujuan' => $d->dest_address]) }}">
            <span class="place-ico">🕘</span>
            <span class="place-text">{{ $d->dest_address }}</span>
            <span class="place-go">Pesan lagi ›</span>
        </a>
    @empty
        <p class="muted home-empty">Belum ada perjalanan. Tujuan yang pernah kamu pesan akan muncul di sini supaya bisa dipesan lagi sekali ketuk.</p>
    @endforelse
</section>

{{-- Ringkasan bulan ini --}}
<section class="home-section">
    <h2>Bulan ini</h2>
    <div class="mini-cards">
        <div class="mini-card"><small>Perjalanan</small><b>{{ $month['trips'] }}</b></div>
        <div class="mini-card"><small>Pengeluaran</small><b>{{ $rp($month['spent']) }}</b></div>
    </div>
</section>

{{-- Info --}}
<section class="promo-card">
    <div>
        <b>Tarif jelas sebelum berangkat</b>
        <span>Mulai {{ $rp(\App\Services\FareCalculator::MIN_PRICE) }} · {{ $rp(\App\Services\FareCalculator::PRICE_PER_KM) }}/km · dihitung dari rute jalan</span>
    </div>
    <span class="promo-ico">🛵</span>
</section>
@endsection
