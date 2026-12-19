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
        <small>{{ $isDriver ? 'Total pendapatan bersih' : 'Total pengeluaran' }}</small>
        <b>{{ $rp($totalMoney) }}</b>
    </div>
    @if ($isDriver)
        <div class="stat">
            <small>Rating kamu</small>
            @if ($rating['count'] > 0)
                <b><span class="star-ico">★</span> {{ number_format($rating['avg'], 1, ',', '.') }}</b>
                <small>dari {{ $rating['count'] }} penilaian</small>
            @else
                <b>–</b>
                <small>Belum ada penilaian</small>
            @endif
        </div>
    @endif
</div>

@if ($rides->isEmpty())
    <p class="empty">Belum ada perjalanan.
        <a href="{{ auth()->user()->homeRoute() }}">{{ $isDriver ? 'Mulai narik' : 'Pesan ojek sekarang' }}</a>
    </p>
@else
    <ul class="history-list">
        @foreach ($rides as $ride)
            @php $other = $isDriver ? $ride->passenger : $ride->driver; @endphp
            <li class="history-item" id="ride-{{ $ride->id }}">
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
                        @if ($other)
                            <button type="button" class="name-link" data-profile-id="{{ $other->id }}" title="Lihat profil">{{ $other->name }}</button>
                        @else
                            <b>-</b>
                        @endif
                        @if (! $isDriver && $other?->vehicle_plate) <span class="plate">{{ $other->vehicle_plate }}</span> @endif
                    </span>
                    <span>{{ number_format($ride->distance_km, 1, ',', '.') }} km · <b>{{ $rp($ride->price) }}</b></span>
                </div>

                @if ($ride->rating)
                    <div class="history-rating">
                        <span class="stars-static sm" aria-label="{{ $ride->rating }} dari 5 bintang">{{ str_repeat('★', $ride->rating) }}<span class="off">{{ str_repeat('★', 5 - $ride->rating) }}</span></span>
                        @if ($ride->review)
                            <p class="review-text">“{{ $ride->review }}”</p>
                        @endif
                    </div>
                @elseif (! $isDriver && $ride->canBeRated())
                    <form method="POST" action="{{ route('passenger.rides.rate', $ride) }}" class="history-rate-form">
                        @csrf
                        <fieldset class="star-radio">
                            <legend>Beri nilai driver</legend>
                            @for ($n = 5; $n >= 1; $n--)
                                <input type="radio" name="rating" value="{{ $n }}" id="r{{ $ride->id }}-{{ $n }}" required>
                                <label for="r{{ $ride->id }}-{{ $n }}" title="{{ $n }} bintang">★</label>
                            @endfor
                        </fieldset>
                        <input type="text" name="review" maxlength="500" placeholder="Ulasan (opsional)">
                        <button type="submit" class="btn btn-sm btn-primary">Kirim</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>

    <div class="pagination-wrap">{{ $rides->links('partials.pagination') }}</div>
@endif
@endsection
