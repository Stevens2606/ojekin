@extends('layouts.app')

@section('title', 'Pesanan')
@section('main_class', 'admin-container')

@php $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.'); @endphp

@section('content')
<div class="admin-head">
    <div>
        <h1>Pesanan</h1>
        <p class="muted">{{ $summary['total'] }} pesanan · pendapatan dari yang selesai {{ $rp($summary['revenue']) }}</p>
    </div>
</div>

<form method="GET" class="admin-filter">
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="No. pesanan, alamat, nama penumpang/driver…">
    <select name="status">
        <option value="">Semua status</option>
        @foreach (\App\Models\Ride::STATUS_LABELS as $key => $label)
            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
        @endforeach
    </select>
    <label class="date-field">Dari <input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
    <label class="date-field">Sampai <input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
    <button class="btn btn-sm btn-primary">Terapkan</button>
    @if (array_filter($filters)) <a href="{{ route('admin.rides') }}" class="btn btn-sm">Reset</a> @endif
</form>

<section class="card-block flush">
    <div class="table-wrap">
        <table class="admin-table">
            <thead>
                <tr><th>#</th><th>Waktu</th><th>Penumpang</th><th>Driver</th><th>Rute</th><th class="num">Jarak</th><th class="num">Harga</th><th>Status</th></tr>
            </thead>
            <tbody>
                @forelse ($rides as $r)
                    <tr class="clickable-row" onclick="if (!event.target.closest('a')) location.href='{{ route('admin.rides.show', $r) }}'">
                        <td><a href="{{ route('admin.rides.show', $r) }}"><b>#{{ $r->id }}</b></a></td>
                        <td><small>{{ $r->created_at->translatedFormat('d M Y') }}<br>{{ $r->created_at->format('H:i') }}</small></td>
                        <td>@if ($r->passenger) <a href="{{ route('admin.users.show', $r->passenger) }}">{{ $r->passenger->name }}</a> @else - @endif</td>
                        <td>@if ($r->driver) <a href="{{ route('admin.users.show', $r->driver) }}">{{ $r->driver->name }}</a> @else <span class="muted">–</span> @endif</td>
                        <td class="route-cell"><small><span class="dot-g"></span>{{ \Illuminate\Support\Str::limit($r->pickup_address ?? '-', 34) }}<br><span class="dot-r"></span>{{ \Illuminate\Support\Str::limit($r->dest_address ?? '-', 34) }}</small></td>
                        <td class="num">{{ number_format($r->distance_km, 1, ',', '.') }} km</td>
                        <td class="num">{{ $rp($r->price) }}</td>
                        <td>@include('admin.partials.ride-status', ['ride' => $r])</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="muted center">Tidak ada pesanan yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<div class="pagination-wrap">{{ $rides->links() }}</div>
@endsection
