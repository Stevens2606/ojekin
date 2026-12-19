@extends('layouts.app')

@section('title', 'Pesan Ojek')
@section('main_class', 'map-layout')

@section('content')
<div id="map"></div>

<div class="map-fab">
    <button type="button" class="fab-btn" id="btn-gps" title="Pakai lokasi saya" aria-label="Pakai lokasi saya">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3.2" fill="currentColor"/><circle cx="12" cy="12" r="7" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        <span>Lokasi saya</span>
    </button>
    @include('partials.zoom-bar', ['withDriver' => true])
</div>

<section class="sheet" id="sheet">
    {{-- Tahap 1: pilih titik & lihat harga --}}
    <div id="panel-order">
        <div class="order-head">
            <div>
                <small class="eyebrow">🏍️ Ojekin Ride</small>
                <h2>Mau ke mana, {{ explode(' ', auth()->user()->name)[0] }}?</h2>
            </div>
        </div>

        <div class="points">
            <div class="route-card">
                <div class="point active" data-target="pickup">
                    <span class="dot pickup"></span>
                    <label class="txt">
                        <small>Titik jemput</small>
                        <input type="text" id="pickup-text" class="point-input" data-target="pickup"
                               placeholder="Ketik alamat, klik peta, atau pakai GPS" autocomplete="off">
                    </label>
                </div>
                <div class="point" data-target="dest">
                    <span class="dot dest"></span>
                    <label class="txt">
                        <small>Tujuan</small>
                        <input type="text" id="dest-text" class="point-input" data-target="dest"
                               placeholder="Mau diantar ke mana?" autocomplete="off">
                    </label>
                </div>
                <button type="button" class="swap-btn" id="btn-swap" title="Tukar jemput & tujuan" aria-label="Tukar titik jemput dan tujuan" disabled>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4v15m0 0-3.5-3.5M8 19l3.5-3.5M16 20V5m0 0-3.5 3.5M16 5l3.5 3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </div>
            <ul class="suggestions" id="suggestions" role="listbox" hidden></ul>
        </div>
        <p class="hint" id="hint">Ketik alamat lalu pilih dari daftar, atau klik peta untuk menaruh titik.</p>

        <div class="quote" id="quote" hidden>
            <div class="quote-service">
                <span class="quote-ico">🏍️</span>
                <div>
                    <b>Ojekin Ride</b>
                    <small><span id="quote-distance">-</span> <span id="quote-source" class="quote-source"></span> · ± <span id="quote-eta">-</span></small>
                </div>
            </div>
            <div class="quote-price">
                <span class="price" id="quote-price">-</span>
                <small id="quote-pay">Bayar tunai</small>
            </div>
        </div>
        <p class="quote-fee" id="quote-fee" hidden></p>
        <div class="pay-methods" id="pay-methods" hidden>
            <button type="button" class="pay-opt" data-method="cash"><b>💵 Tunai</b><small>Bayar ke driver</small></button>
            <button type="button" class="pay-opt" data-method="wallet"><b>👛 OjekinPay</b><small id="pay-wallet-sub">Saldo -</small></button>
        </div>
        <a href="{{ route('wallet.index') }}" class="quote-fee" id="pay-topup" hidden>Saldo OjekinPay kurang. Isi saldo dulu ›</a>

        <button type="button" class="btn btn-primary btn-block btn-lg" id="btn-order" disabled>Pesan Ojek</button>
    </div>

    {{-- Tahap 2: pesanan berjalan --}}
    <div id="panel-ride" hidden></div>
</section>
@endsection

@push('scripts')
<script>
    window.OJEKIN_PASSENGER = {
        activeRide: @json($activeRide),
        prefillDest: @json($prefillDest ?? null),
        cancelReasons: @json(\App\Services\CancellationPolicy::PASSENGER_REASONS),
        focusDest: @json($focusDest ?? false),
        urls: {
            chat: @json(url('/pesanan/__ID__/chat')),
            quote: @json(route('passenger.quote')),
            store: @json(route('passenger.rides.store')),
            current: @json(route('passenger.rides.current')),
            cancel: @json(url('/penumpang/pesanan/__ID__/batal')),
            rate: @json(url('/penumpang/pesanan/__ID__/nilai')),
        },
    };
</script>
<script src="{{ \App\Support\Asset::url('js/passenger.js') }}"></script>
@endpush
