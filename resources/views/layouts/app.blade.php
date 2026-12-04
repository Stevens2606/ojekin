<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0b8a4a">
    <title>@yield('title', 'Ojekin') · Ojekin</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=1">
</head>
<body class="@yield('body_class')">
    <header class="topbar">
        <a href="{{ url('/') }}" class="brand">
            <span class="brand-mark">O</span> Ojekin
        </a>
        @auth
            <nav class="topnav">
                <a href="{{ auth()->user()->homeRoute() }}"
                   class="{{ request()->routeIs('passenger.dashboard', 'driver.dashboard') ? 'active' : '' }}">Beranda</a>
                <a href="{{ route('history') }}" class="{{ request()->routeIs('history') ? 'active' : '' }}">Riwayat</a>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit" class="link-btn">Keluar</button>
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
    <script src="{{ asset('js/common.js') }}?v=1"></script>
    @stack('scripts')
</body>
</html>
