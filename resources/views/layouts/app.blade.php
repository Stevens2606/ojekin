<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
        <meta name="route-url" content="{{ route('route') }}">
        <meta name="profile-url" content="{{ url('/pengguna/__ID__') }}">
        @if (config('services.osrm.url'))
            <meta name="osrm-url" content="{{ rtrim(config('services.osrm.url'), '/') }}/route/v1/{{ config('services.osrm.profile', 'driving') }}">
        @endif
    @endauth
    <meta name="theme-color" content="#0b8a4a">
    <title>@yield('title', 'Ojekin') · Ojekin</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=11">
</head>
<body class="@yield('body_class')">
    <header class="topbar">
        <a href="{{ url('/') }}" class="brand">
            <span class="brand-mark">O</span> Ojekin
        </a>
        @auth
            @php
                $me = auth()->user();
                $initials = collect(explode(' ', trim($me->name)))->filter()->take(2)
                    ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
            @endphp
            <nav class="topnav">
                <a href="{{ $me->homeRoute() }}"
                   class="{{ request()->routeIs('passenger.dashboard', 'driver.dashboard') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11.5 12 5l8 6.5V20h-5v-5H9v5H4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                    <span>Beranda</span>
                </a>
                <a href="{{ route('history') }}" class="{{ request()->routeIs('history') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 8v4l3 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    <span>Riwayat</span>
                </a>
                <a href="{{ route('profile') }}" class="user-chip {{ request()->routeIs('profile') ? 'active' : '' }}" title="Profil saya">
                    <span class="user-avatar">{{ $initials }}</span>
                    <span class="user-meta">
                        <b>{{ \Illuminate\Support\Str::limit($me->name, 18) }}</b>
                        <small>{{ $me->isDriver() ? 'Driver' : 'Penumpang' }} · Profil</small>
                    </span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit" class="link-btn" title="Keluar" aria-label="Keluar">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5H6v14h8M10 12h10m-3-3 3 3-3 3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span>Keluar</span>
                    </button>
                </form>
            </nav>
        @endauth
    </header>

    @if (session('success'))
        <div class="flash flash-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="flash flash-error">{{ session('error') }}</div>
    @endif

    <main class="@yield('main_class', 'container')">
        @yield('content')
    </main>

    <div id="toast" class="toast" hidden></div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="{{ asset('js/common.js') }}?v=9"></script>
    @stack('scripts')
</body>
</html>
