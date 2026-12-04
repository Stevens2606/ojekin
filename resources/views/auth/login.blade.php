@extends('layouts.app')

@section('title', 'Masuk')
@section('body_class', 'auth-page')

@section('content')
<div class="auth-card">
    <h1>Masuk ke Ojekin</h1>
    <p class="muted">Pesan ojek atau mulai narik, semua dari satu aplikasi.</p>

    <form method="POST" action="{{ route('login') }}" class="form">
        @csrf
        <label>Email
            <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email">
        </label>
        @error('email') <p class="error">{{ $message }}</p> @enderror

        <label>Password
            <input type="password" name="password" required autocomplete="current-password">
        </label>

        <label class="check">
            <input type="checkbox" name="remember" value="1"> Ingat saya
        </label>

        <button type="submit" class="btn btn-primary btn-block">Masuk</button>
    </form>

    <p class="center">Belum punya akun? <a href="{{ route('register') }}">Daftar</a></p>

    <div class="demo-box">
        <strong>Akun demo</strong> (password: <code>password</code>)
        <ul>
            <li>Penumpang: <code>penumpang@demo.test</code></li>
            <li>Driver: <code>driver@demo.test</code></li>
        </ul>
    </div>
</div>
@endsection
