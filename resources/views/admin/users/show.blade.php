@extends('layouts.app')

@section('title', $user->name)
@section('main_class', 'admin-container')

@php $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.'); @endphp

@section('content')
<a href="{{ route('admin.users') }}" class="back-link">‹ Semua pengguna</a>

<section class="profile-hero admin-profile">
    <div class="profile-avatar lg">{{ $user->initials() }}</div>
    <div class="profile-id">
        <h1>{{ $user->name }}</h1>
        <div class="profile-tags">
            <span class="role-tag">{{ $user->isDriver() ? '🏍️' : ($user->isAdmin() ? '🛡️' : '🧍') }} {{ $user->roleLabel() }}</span>
            @if ($user->vehicle_plate) <span class="plate">{{ $user->vehicle_plate }}</span> @endif
            @include('admin.partials.user-status', ['user' => $user])
        </div>
        <small>{{ $user->email }} · {{ $user->phone ?? '-' }} · terdaftar {{ $user->created_at?->translatedFormat('d F Y') }}</small>
        @unless ($user->isAdmin())
            <small>Saldo OjekinPay: <b>{{ \App\Support\Money::rupiah((int) $user->balance) }}</b>@if ($user->cancel_fee_due) · biaya batal tertunda {{ \App\Support\Money::rupiah($user->cancel_fee_due) }}@endif</small>
        @endunless
    </div>
</section>

@if ($user->status_reason && !$user->isActive())
    <div class="flash flash-error inline-flash">Alasan: {{ $user->status_reason }} <small>({{ $user->status_changed_at?->translatedFormat('d M Y H:i') }})</small></div>
@endif

{{-- Tindakan admin --}}
@unless ($user->isAdmin())
    <section class="card-block">
        <h2>Tindakan</h2>
        @if ($user->isPending())
            <p class="muted">Driver ini baru mendaftar. Periksa data dan plat nomornya, lalu setujui supaya bisa menerima pesanan.</p>
            <div class="action-row">
                <form method="POST" action="{{ route('admin.users.status', $user) }}">
                    @csrf <input type="hidden" name="action" value="approve">
                    <button class="btn btn-primary">✓ Setujui driver</button>
                </form>
                <form method="POST" action="{{ route('admin.users.status', $user) }}" class="reason-form">
                    @csrf <input type="hidden" name="action" value="reject">
                    <input type="text" name="reason" placeholder="Alasan penolakan (mis. plat tidak valid)" required maxlength="255">
                    <button class="btn btn-danger">Tolak</button>
                </form>
            </div>
        @elseif ($user->isSuspended())
            <form method="POST" action="{{ route('admin.users.status', $user) }}">
                @csrf <input type="hidden" name="action" value="activate">
                <button class="btn btn-primary">Aktifkan kembali</button>
            </form>
        @else
            <p class="muted">Akun yang diblokir langsung dikeluarkan dari web & aplikasi dan tidak bisa masuk lagi. Pesanannya yang sedang berjalan ikut dibatalkan tanpa biaya, kecuali penumpang yang sudah dijemput.</p>
            <form method="POST" action="{{ route('admin.users.status', $user) }}" class="reason-form"
                  onsubmit="return confirm('Blokir akun {{ addslashes($user->name) }}?')">
                @csrf <input type="hidden" name="action" value="suspend">
                <input type="text" name="reason" placeholder="Alasan pemblokiran" required maxlength="255">
                <button class="btn btn-danger">Blokir akun</button>
            </form>
        @endif
        @error('reason') <p class="error">{{ $message }}</p> @enderror
    </section>
@endunless

@if ($profile)
    <div class="kpi-grid">
        <div class="kpi"><small>Total pesanan</small><b>{{ $stats['total'] }}</b></div>
        <div class="kpi"><small>Selesai</small><b>{{ $stats['completed'] }}</b></div>
        <div class="kpi"><small>Dibatalkan</small><b>{{ $stats['cancelled'] }}</b></div>
        <div class="kpi"><small>{{ $user->isDriver() ? 'Pendapatan' : 'Pengeluaran' }}</small><b>{{ $rp($stats['money']) }}</b></div>
        @if ($user->isDriver())
            <div class="kpi"><small>Rating</small><b>{{ $profile['rating']['count'] ? '★ '.number_format($profile['rating']['avg'], 1, ',', '.') : '–' }}</b><span>{{ $profile['rating']['count'] }} penilaian</span></div>
        @endif
    </div>

    @if ($user->isDriver() && $profile['rating']['count'] > 0)
        <section class="card-block">
            <h2>Ulasan penumpang</h2>
            @include('profile.partials.reviews', ['profile' => $profile])
        </section>
    @endif

    <section class="card-block flush">
        <div class="block-head padded"><h2>Pesanan terakhir</h2></div>
        <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th>#</th><th>Waktu</th><th>{{ $user->isDriver() ? 'Penumpang' : 'Driver' }}</th><th>Rute</th><th class="num">Harga</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($rides as $r)
                        @php $other = $user->isDriver() ? $r->passenger : $r->driver; @endphp
                        <tr>
                            <td><a href="{{ route('admin.rides.show', $r) }}">#{{ $r->id }}</a></td>
                            <td><small>{{ $r->created_at->translatedFormat('d M Y H:i') }}</small></td>
                            <td>@if ($other) <a href="{{ route('admin.users.show', $other) }}">{{ $other->name }}</a> @else - @endif</td>
                            <td><small>{{ \Illuminate\Support\Str::limit($r->pickup_address, 30) }} → {{ \Illuminate\Support\Str::limit($r->dest_address, 30) }}</small></td>
                            <td class="num">{{ $rp($r->price) }}</td>
                            <td>@include('admin.partials.ride-status', ['ride' => $r])</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted center">Belum ada pesanan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endif
@endsection
