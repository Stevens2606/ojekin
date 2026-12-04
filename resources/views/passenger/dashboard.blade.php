@extends('layouts.app')

@section('title', 'Pesan Ojek')
@section('main_class', 'map-layout')

@section('content')
<div id="map"></div>

<div class="map-fab">
    <button type="button" class="btn btn-sm" id="btn-gps" title="Pakai lokasi saya">📍 Lokasi saya</button>
</div>

<section class="sheet" id="sheet">
    {{-- Tahap 1: pilih titik & lihat harga --}}
    <div id="panel-order">
        <h2>Mau ke mana, {{ explode(' ', auth()->user()->name)[0] }}?</h2>

        <div class="points">
            <button type="button" class="point active" data-target="pickup">
                <span class="dot pickup"></span>
                <span class="txt"><small>Titik jemput</small><span id="pickup-text">Klik peta atau pakai GPS</span></span>
            </button>
            <button type="button" class="point" data-target="dest">
                <span class="dot dest"></span>
                <span class="txt"><small>Tujuan</small><span id="dest-text">Klik peta untuk memilih</span></span>
            </button>
        </div>
        <p class="hint" id="hint">Pilih kotak di atas, lalu klik peta untuk menaruh titiknya.</p>

        <div class="quote" id="quote" hidden>
            <div>
                <small>Estimasi jarak</small><br>
                <b id="quote-distance">-</b>
            </div>
            <div style="text-align:right">
                <small>Harga</small><br>
                <span class="price" id="quote-price">-</span>
            </div>
        </div>

        <button type="button" class="btn btn-primary btn-block" id="btn-order" disabled>Pesan Ojek</button>
    </div>

    {{-- Tahap 2: pesanan berjalan --}}
    <div id="panel-ride" hidden></div>
</section>
@endsection

@push('scripts')
<script>
    window.OJEKIN_PASSENGER = {
        activeRide: @json($activeRide),
        urls: {
            quote: @json(route('passenger.quote')),
            store: @json(route('passenger.rides.store')),
            current: @json(route('passenger.rides.current')),
            cancel: @json(url('/penumpang/pesanan/__ID__/batal')),
        },
    };
</script>
<script src="{{ asset('js/passenger.js') }}?v=1"></script>
@endpush
