@extends('layouts.app')

@section('title', 'Pesanan #'.$ride->id)
@section('main_class', 'admin-container')

@php
    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $fmt = fn ($t) => $t?->translatedFormat('d M Y, H:i:s');
    $steps = [
        ['Dipesan', $ride->created_at, 'Penumpang membuat pesanan'],
        ['Diterima driver', $ride->accepted_at, $ride->driver ? $ride->driver->name.' menerima pesanan'.($ride->pickup_eta_at ? ' · perkiraan tiba '.$ride->pickup_eta_at->format('H:i') : '') : null],
        ['Driver tiba di titik jemput', $ride->arrived_at, null],
        ['Penumpang dijemput', $ride->picked_up_at, null],
        ['Selesai', $ride->completed_at, null],
    ];
    if ($ride->status === 'cancelled') {
        $steps[] = ['Dibatalkan', $ride->cancelled_at ?? $ride->updated_at,
            (['admin' => 'Oleh admin', 'driver' => 'Oleh driver', 'system' => 'Otomatis'][$ride->cancelled_by] ?? 'Oleh penumpang').($ride->cancel_reason ? ': '.$ride->cancel_reason : '')
            .($ride->cancel_fee ? ' · biaya Rp '.number_format($ride->cancel_fee, 0, ',', '.') : '')];
    }
    $minutes = $ride->completed_at && $ride->picked_up_at ? $ride->picked_up_at->diffInMinutes($ride->completed_at) : null;
@endphp

@section('content')
<a href="{{ route('admin.rides') }}" class="back-link">‹ Semua pesanan</a>

<div class="admin-head">
    <div>
        <h1>Pesanan #{{ $ride->id }} @include('admin.partials.ride-status', ['ride' => $ride])</h1>
        <p class="muted">{{ $fmt($ride->created_at) }}</p>
    </div>
</div>

<div class="admin-grid wide-left">
    <section class="card-block flush">
        <div id="ride-map" class="admin-map tall"></div>
    </section>

    <div class="stack">
        <section class="card-block">
            <h2>Ringkasan</h2>
            <dl class="kv">
                <dt>Penumpang</dt>
                <dd>@if ($ride->passenger) <a href="{{ route('admin.users.show', $ride->passenger) }}">{{ $ride->passenger->name }}</a> · {{ $ride->passenger->phone }} @else - @endif</dd>
                <dt>Driver</dt>
                <dd>@if ($ride->driver) <a href="{{ route('admin.users.show', $ride->driver) }}">{{ $ride->driver->name }}</a> · <span class="plate">{{ $ride->driver->vehicle_plate }}</span> @else <span class="muted">Belum ada</span> @endif</dd>
                <dt>Jemput</dt><dd>{{ $ride->pickup_address ?? '-' }}</dd>
                <dt>Tujuan</dt><dd>{{ $ride->dest_address ?? '-' }}</dd>
                <dt>Jarak</dt><dd>{{ number_format($ride->distance_km, 2, ',', '.') }} km @if ($minutes !== null) · {{ $minutes }} menit di perjalanan @endif</dd>
                <dt>Harga</dt><dd><b>{{ $rp($ride->price) }}</b> ({{ $ride->payment_method === 'wallet' ? 'OjekinPay' : 'tunai' }})
                    @if ($ride->extra_fee) <br><small class="muted">termasuk biaya pembatalan sebelumnya {{ $rp($ride->extra_fee) }}</small> @endif</dd>
                @if ($ride->status === 'completed' && $ride->commission)
                    <dt>Komisi aplikasi</dt><dd>{{ $rp($ride->commission) }}</dd>
                    <dt>Pendapatan driver</dt><dd>{{ $rp($ride->driver_earning) }}</dd>
                @endif
                @if ($ride->rating)
                    <dt>Rating</dt>
                    <dd><span class="stars-static sm">{{ str_repeat('★', $ride->rating) }}<span class="off">{{ str_repeat('★', 5 - $ride->rating) }}</span></span>
                        @if ($ride->review) <br><span class="review-text">“{{ $ride->review }}”</span> @endif</dd>
                @endif
            </dl>
        </section>

        <section class="card-block">
            <h2>Linimasa</h2>
            <ol class="timeline">
                @foreach ($steps as [$label, $time, $note])
                    <li class="{{ $time ? 'done' : '' }} {{ $label === 'Dibatalkan' ? 'cancel' : '' }}">
                        <b>{{ $label }}</b>
                        <small>{{ $time ? $fmt($time) : 'belum' }}</small>
                        @if ($note && $time) <small class="muted">{{ $note }}</small> @endif
                    </li>
                @endforeach
            </ol>
        </section>

        @if ($ride->isActive())
            <section class="card-block danger-zone">
                <h2>Batalkan pesanan</h2>
                <p class="muted">Pakai bila pesanan macet, misalnya driver tidak bergerak atau tidak bisa dihubungi. Penumpang & driver akan melihat pesanan ini dibatalkan.</p>
                <form method="POST" action="{{ route('admin.rides.cancel', $ride) }}" class="reason-form"
                      onsubmit="return confirm('Batalkan pesanan #{{ $ride->id }}?')">
                    @csrf
                    <input type="text" name="reason" placeholder="Alasan pembatalan" required maxlength="255">
                    <button class="btn btn-danger">Batalkan</button>
                </form>
                @error('reason') <p class="error">{{ $message }}</p> @enderror
            </section>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const { createMap, icons, createRouteLine } = window.Ojekin;
    const r = @json($ride->toClientArray());
    const map = createMap('ride-map', [r.pickup.lat, r.pickup.lng], 14);
    L.marker([r.pickup.lat, r.pickup.lng], { icon: icons.pickup() }).bindTooltip('Jemput').addTo(map);
    L.marker([r.dest.lat, r.dest.lng], { icon: icons.dest() }).bindTooltip('Tujuan').addTo(map);
    const pts = [[r.pickup.lat, r.pickup.lng], [r.dest.lat, r.dest.lng]];
    if (r.driver && r.driver.lat !== null && ['accepted', 'picked_up'].includes(r.status)) {
        L.marker([r.driver.lat, r.driver.lng], { icon: icons.bike() }).bindTooltip('Posisi driver').addTo(map);
        pts.push([r.driver.lat, r.driver.lng]);
    }
    map.fitBounds(pts, { padding: [40, 40], maxZoom: 16 });
    createRouteLine(map).show(r.pickup, r.dest).then(() => {});
})();
</script>
@endpush
