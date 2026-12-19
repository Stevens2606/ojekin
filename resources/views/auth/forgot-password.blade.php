@extends('layouts.app')

@section('title', 'Lupa password')
@section('body_class', 'auth-page')

@section('content')
<div class="auth-card">
    <h1>Lupa password</h1>
    <p class="muted">Tulis email akunmu. Kami kirim tautan untuk membuat password baru.</p>

    @error('email')
        <div class="flash flash-error" role="alert">{{ $message }}</div>
    @enderror

    <form method="POST" action="{{ route('password.email') }}" class="form">
        @csrf
        <label>Email
            <input type="email" name="email" value="{{ old('email') }}" required maxlength="150" autofocus autocomplete="email">
        </label>
        <button type="submit" class="btn btn-primary btn-block">Kirim tautan</button>
    </form>

    <p class="center"><a href="{{ route('login') }}">Kembali ke halaman masuk</a></p>
</div>
@endsection
