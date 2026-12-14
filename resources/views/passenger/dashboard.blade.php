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
                           placeholder="Ketik alamat tujuan atau klik peta" autocomplete="off">
                </label>
            </div>
            <ul class="suggestions" id="suggestions" role="listbox" hidden></ul>
        </div>
        <p class="hint" id="hint">Ketik alamat lalu pilih dari daftar, atau klik peta untuk menaruh titik.</p>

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
            rate: @json(url('/penumpang/pesanan/__ID__/nilai')),
        },
    };
</script>
<script src="{{ asset('js/passenger.js') }}?v=4"></script>
@endpush
