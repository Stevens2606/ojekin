@extends('layouts.app')

@section('title', 'Profil saya')

@php
    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $isDriver = $user->isDriver();
    $rating = $profile['rating'] ?? null;
@endphp

@section('content')
<div class="profile-page">
    {{-- Kartu identitas --}}
    <section class="profile-hero">
        <div class="profile-avatar lg">{{ $profile['initials'] }}</div>
        <div class="profile-id">
            <h1>{{ $user->name }}</h1>
            <div class="profile-tags">
                <span class="role-tag {{ $user->role }}">{{ $isDriver ? '🏍️ Driver' : '🧍 Penumpang' }}</span>
                @if ($isDriver && $user->vehicle_plate)
                    <span class="plate">{{ $user->vehicle_plate }}</span>
                @endif
            </div>
            <small>Bergabung sejak {{ $profile['member_since'] }} · {{ $user->email }}</small>
        </div>
    </section>

    {{-- Statistik --}}
    <div class="stats">
        <div class="stat">
            <small>Perjalanan selesai</small>
            <b>{{ $profile['completed_trips'] }}</b>
        </div>
        <div class="stat">
            <small>{{ $isDriver ? 'Total pendapatan bersih' : 'Total pengeluaran' }}</small>
            <b>{{ $rp($totalMoney) }}</b>
        </div>
        @if ($isDriver)
            <div class="stat">
                <small>Rating</small>
                @if ($rating['count'] > 0)
                    <b><span class="star-ico">★</span> {{ number_format($rating['avg'], 1, ',', '.') }}</b>
                    <small>dari {{ $rating['count'] }} penilaian</small>
                @else
                    <b>–</b><small>Belum ada penilaian</small>
                @endif
            </div>
        @else
            <div class="stat">
                <small>Rating diberikan</small>
                <b>{{ $profile['ratings_given'] }}</b>
                <small>{{ $profile['cancelled_trips'] }} kali membatalkan</small>
            </div>
        @endif
    </div>

    @if ($isDriver && $rating['count'] > 0)
        <section class="card-block">
            <h2>Ulasan penumpang</h2>
            @include('profile.partials.reviews', ['profile' => $profile])
        </section>
    @endif

    {{-- Ubah data --}}
    <section class="card-block">
        <h2>Ubah data diri</h2>
        <form method="POST" action="{{ route('profile.update') }}" class="form profile-form">
            @csrf
            @method('PUT')
            <label>Nama lengkap
                <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="100" autocomplete="name">
            </label>
            @error('name') <p class="error">{{ $message }}</p> @enderror

            <label>No. HP
                <input type="tel" name="phone" value="{{ old('phone', $user->phone) }}" required maxlength="20" autocomplete="tel" placeholder="08xxxxxxxxxx">
            </label>
            @error('phone') <p class="error">{{ $message }}</p> @enderror

            @if ($isDriver)
                <label>Plat nomor kendaraan
                    <input type="text" name="vehicle_plate" value="{{ old('vehicle_plate', $user->vehicle_plate) }}" required maxlength="20" style="text-transform:uppercase">
                </label>
                @error('vehicle_plate') <p class="error">{{ $message }}</p> @enderror
            @endif

            <label>Email
                <input type="email" value="{{ $user->email }}" disabled>
            </label>
            <small class="muted">Email dipakai untuk login dan tidak bisa diubah.</small>

            <button type="submit" class="btn btn-primary">Simpan perubahan</button>
        </form>
    </section>

    <section class="card-block">
        <h2>Ganti password</h2>
        <form method="POST" action="{{ route('profile.password') }}" class="form profile-form">
            @csrf
            @method('PUT')
            <label>Password lama
                <input type="password" name="current_password" required autocomplete="current-password">
            </label>
            @error('current_password', 'password') <p class="error">{{ $message }}</p> @enderror

            <label>Password baru (min. 8 karakter)
                <input type="password" name="password" required minlength="8" autocomplete="new-password">
            </label>
            @error('password', 'password') <p class="error">{{ $message }}</p> @enderror

            <label>Ulangi password baru
                <input type="password" name="password_confirmation" required autocomplete="new-password">
            </label>

            <button type="submit" class="btn">Ganti password</button>
        </form>
    </section>
</div>
@endsection
