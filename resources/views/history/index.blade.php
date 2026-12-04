@extends('layouts.app')

@section('title', 'Riwayat')

@php
    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
@endphp

@section('content')
<h1>Riwayat perjalanan</h1>
<p class="muted">{{ $isDriver ? 'Semua penumpang yang pernah kamu antar.' : 'Semua perjalanan yang pernah kamu pesan.' }}</p>

<div class="stats">
    <div class="stat">
        <small>Total perjalanan selesai</small>
        <b>{{ $totalTrips }}</b>
        <small>{{ number_format($totalKm, 1, ',', '.') }} km</small>
    </div>
    <div class="stat">
        <small>{{ $isDriver ? 'Total pendapatan' : 'Total pengeluaran' }}</small>
        <b>{{ $rp($totalMoney) }}</b>
    </div>
</div>

@if ($rides->isEmpty())
    <p class="empty">Belum ada perjalanan.
        <a href="{{ auth()->user()->homeRoute() }}">{{ $isDriver ? 'Mulai narik' : 'Pesan ojek sekarang' }}</a>
    </p>
@else
    <ul class="history-list">
        @foreach ($rides as $ride)
            @php $other = $isDriver ? $ride->passenger : $ride->driver; @endphp
            <li class="history-item">
                <div class="ride-head">
                    <b>#{{ $ride->id }} · {{ $ride->created_at->translatedFormat('d M Y, H:i') }}</b>
                    <span class="status-pill status-{{ $ride->status }}">{{ $ride->statusLabel() }}</span>
                </div>
                <div class="route-lines">
                    <div><span class="dot pickup"></span><span>{{ $ride->pickup_address ?: 'Titik jemput' }}</span></div>
                    <div><span class="dot dest"></span><span>{{ $ride->dest_address ?: 'Tujuan' }}</span></div>
                </div>
                <div class="history-foot">
                    <span>
                        {{ $isDriver ? 'Penumpang' : 'Driver' }}:
                        <b>{{ $other?->name ?? '-' }}</b>
                        @if (! $isDriver && $other?->vehicle_plate) <span class="plate">{{ $other->vehicle_plate }}</span> @endif
                    </span>
                    <span>{{ number_format($ride->distance_km, 1, ',', '.') }} km · <b>{{ $rp($ride->price) }}</b></span>
                </div>
            </li>
        @endforeach
    </ul>

    <div class="pagination-wrap">{{ $rides->links('partials.pagination') }}</div>
@endif
@endsection
