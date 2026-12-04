@extends('layouts.app')

@section('title', 'Daftar')
@section('body_class', 'auth-page')

@section('content')
<div class="auth-card">
    <h1>Buat akun</h1>
    <p class="muted">Pilih peranmu: penumpang atau driver.</p>

    @if ($errors->any())
        <div class="flash flash-error">
            <ul class="plain">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('register') }}" class="form" id="register-form">
        @csrf

        <div class="role-picker">
            <label class="role-option">
                <input type="radio" name="role" value="passenger" {{ old('role', 'passenger') === 'passenger' ? 'checked' : '' }}>
                <span><b>🧍 Penumpang</b><small>Pesan ojek</small></span>
            </label>
            <label class="role-option">
                <input type="radio" name="role" value="driver" {{ old('role') === 'driver' ? 'checked' : '' }}>
                <span><b>🏍️ Driver</b><small>Antar penumpang</small></span>
            </label>
        </div>

        <label>Nama lengkap
            <input type="text" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name">
        </label>
        <label>Email
            <input type="email" name="email" value="{{ old('email') }}" required autocomplete="email">
        </label>
        <label>No. HP
            <input type="tel" name="phone" value="{{ old('phone') }}" required maxlength="20" placeholder="08xxxxxxxxxx" autocomplete="tel">
        </label>
        <label id="plate-field">Plat nomor kendaraan
            <input type="text" name="vehicle_plate" value="{{ old('vehicle_plate') }}" maxlength="20" placeholder="B 1234 XYZ">
        </label>
        <label>Password (min. 8 karakter)
            <input type="password" name="password" required minlength="8" autocomplete="new-password">
        </label>
        <label>Ulangi password
            <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
        </label>

        <button type="submit" class="btn btn-primary btn-block">Daftar</button>
    </form>

    <p class="center">Sudah punya akun? <a href="{{ route('login') }}">Masuk</a></p>
</div>
@endsection

@push('scripts')
<script>
    // Tampilkan kolom plat nomor hanya kalau memilih "Driver".
    (function () {
        const form = document.getElementById('register-form');
        const plate = document.getElementById('plate-field');
        function sync() {
            const isDriver = form.querySelector('input[name=role]:checked').value === 'driver';
            plate.hidden = !isDriver;
            plate.querySelector('input').required = isDriver;
        }
        form.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush
