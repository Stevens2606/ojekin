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
    {{-- PWA: bisa dipasang ke layar utama HP --}}
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('icons/favicon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Ojekin">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title>@yield('title', 'Ojekin') · Ojekin</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/app.css') }}">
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
                @if ($me->isAdmin())
                    @php $pendingDrivers = \App\Models\User::where('role', 'driver')->where('status', 'pending')->count(); @endphp
                    <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 13h6V4H4zm10 7h6v-9h-6zM4 20h6v-4H4zm10-13h6V4h-6z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                        <span>Dasbor</span>
                    </a>
                    <a href="{{ route('admin.users') }}" class="{{ request()->routeIs('admin.users*') ? 'active' : '' }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5M16 4.5a3.5 3.5 0 0 1 0 7M18.5 14.8c1.7.8 2.7 2.6 3 5.2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        <span>Pengguna</span>
                        @if ($pendingDrivers > 0) <span class="nav-badge" title="Driver menunggu verifikasi">{{ $pendingDrivers }}</span> @endif
                    </a>
                    <a href="{{ route('admin.rides') }}" class="{{ request()->routeIs('admin.rides*') ? 'active' : '' }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h12v16H6z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 9h6M9 13h6M9 17h3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        <span>Pesanan</span>
                    </a>
                @else
                    <a href="{{ $me->homeRoute() }}"
                       class="{{ request()->routeIs('passenger.dashboard', 'driver.dashboard', 'passenger.book', 'driver.map') ? 'active' : '' }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11.5 12 5l8 6.5V20h-5v-5H9v5H4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                        <span>Beranda</span>
                    </a>
                    <a href="{{ route('history') }}" class="{{ request()->routeIs('history') ? 'active' : '' }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 8v4l3 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        <span>Riwayat</span>
                    </a>
                    <a href="{{ route('wallet.index') }}" class="{{ request()->routeIs('wallet.*') ? 'active' : '' }}" title="Saldo OjekinPay">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H18v3M4 7.5V17a2 2 0 0 0 2 2h14V8H6.5A2.5 2.5 0 0 1 4 7.5Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="16" cy="13.5" r="1.3" fill="currentColor"/></svg>
                        <span>{{ \App\Support\Money::rupiah((int) $me->balance) }}</span>
                    </a>
                @endif
                <a href="{{ route('profile') }}" class="user-chip {{ request()->routeIs('profile') ? 'active' : '' }}" title="Profil saya">
                    <span class="user-avatar">{{ $initials }}</span>
                    <span class="user-meta">
                        <b>{{ \Illuminate\Support\Str::limit($me->name, 18) }}</b>
                        <small>{{ $me->roleLabel() }} · Profil</small>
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
    <script src="{{ \App\Support\Asset::url('js/common.js') }}"></script>
    {{-- Banner "Pasang Ojekin" (muncul otomatis bila browser mendukung) --}}
    <div class="install-banner" id="install-banner" role="dialog" aria-label="Pasang aplikasi Ojekin" hidden>
        <img src="{{ asset('icons/icon-192.png') }}" alt="" width="40" height="40">
        <div class="install-text"><b>Pasang Ojekin di HP-mu</b><small>Buka lebih cepat, tampil seperti aplikasi.</small></div>
        <button type="button" class="btn btn-primary install-btn" hidden>Pasang</button>
        <button type="button" class="install-close" aria-label="Tutup">✕</button>
    </div>
    <script src="{{ \App\Support\Asset::url('js/pwa.js') }}"></script>
    @stack('scripts')
</body>
</html>
