@extends('layouts.app')

@section('title', 'Pengguna')
@section('main_class', 'admin-container')

@php
    $tab = fn (array $q) => route('admin.users', array_filter($q));
    $isTab = fn (?string $role, ?string $status) => ($filters['role'] ?? null) === $role && ($filters['status'] ?? null) === $status;
@endphp

@section('content')
<div class="admin-head">
    <div>
        <h1>Pengguna</h1>
        <p class="muted">{{ $counts['passenger'] }} penumpang · {{ $counts['driver'] }} driver</p>
    </div>
</div>

<nav class="admin-tabs">
    <a href="{{ $tab([]) }}" class="{{ $isTab(null, null) ? 'active' : '' }}">Semua</a>
    <a href="{{ $tab(['role' => 'passenger']) }}" class="{{ $isTab('passenger', null) ? 'active' : '' }}">Penumpang</a>
    <a href="{{ $tab(['role' => 'driver']) }}" class="{{ $isTab('driver', null) ? 'active' : '' }}">Driver</a>
    <a href="{{ $tab(['role' => 'driver', 'status' => 'pending']) }}" class="{{ $isTab('driver', 'pending') ? 'active' : '' }}">
        Menunggu verifikasi @if ($counts['pending']) <span class="nav-badge">{{ $counts['pending'] }}</span> @endif
    </a>
    <a href="{{ $tab(['status' => 'suspended']) }}" class="{{ $isTab(null, 'suspended') ? 'active' : '' }}">Diblokir ({{ $counts['suspended'] }})</a>
</nav>

<form method="GET" class="admin-filter">
    @foreach (['role', 'status'] as $keep)
        @if (!empty($filters[$keep])) <input type="hidden" name="{{ $keep }}" value="{{ $filters[$keep] }}"> @endif
    @endforeach
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari nama, email, no. HP, atau plat…">
    <button class="btn btn-sm btn-primary">Cari</button>
    @if (!empty($filters['q'])) <a href="{{ $tab(['role' => $filters['role'] ?? null, 'status' => $filters['status'] ?? null]) }}" class="btn btn-sm">Reset</a> @endif
</form>

<section class="card-block flush">
    <div class="table-wrap">
        <table class="admin-table">
            <thead>
                <tr><th>Pengguna</th><th>Peran</th><th>Kontak</th><th>Status</th><th>Terdaftar</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($users as $u)
                    <tr class="{{ $u->isPending() ? 'row-highlight' : '' }}">
                        <td>
                            <div class="user-cell">
                                <span class="profile-avatar sm">{{ $u->initials() }}</span>
                                <div><a href="{{ route('admin.users.show', $u) }}"><b>{{ $u->name }}</b></a><br><small class="muted">{{ $u->email }}</small></div>
                            </div>
                        </td>
                        <td>{{ $u->roleLabel() }} @if ($u->vehicle_plate) <br><span class="plate">{{ $u->vehicle_plate }}</span> @endif</td>
                        <td>{{ $u->phone ?? '-' }}</td>
                        <td>
                            @include('admin.partials.user-status', ['user' => $u])
                            @if ($u->isDriver() && $u->is_online && $u->hasFreshLocation()) <br><small class="online-dot">online</small> @endif
                        </td>
                        <td><small>{{ $u->created_at?->translatedFormat('d M Y') }}</small></td>
                        <td class="actions">
                            @if ($u->isPending())
                                <form method="POST" action="{{ route('admin.users.status', $u) }}">
                                    @csrf <input type="hidden" name="action" value="approve">
                                    <button class="btn btn-sm btn-primary">Setujui</button>
                                </form>
                            @endif
                            <a href="{{ route('admin.users.show', $u) }}" class="btn btn-sm">Detail</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted center">Tidak ada pengguna yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<div class="pagination-wrap">{{ $users->links() }}</div>
@endsection
