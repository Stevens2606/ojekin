@extends('layouts.app')

@section('title', 'Buat password baru')
@section('body_class', 'auth-page')

@section('content')
<div class="auth-card">
    <h1>Buat password baru</h1>
    <p class="muted">Setelah diganti, semua perangkat harus masuk lagi.</p>

    @if ($errors->any())
        <div class="flash flash-error" role="alert">
            <ul class="plain">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('password.update') }}" class="form">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label>Email
            <input type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username">
        </label>
        <label>Password baru (min. 8 karakter)
            <input type="password" name="password" required minlength="8" autofocus autocomplete="new-password">
        </label>
        <label>Ulangi password baru
            <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
        </label>
        <button type="submit" class="btn btn-primary btn-block">Simpan password</button>
    </form>

    <p class="center"><a href="{{ route('password.request') }}">Minta tautan baru</a></p>
</div>
@endsection
