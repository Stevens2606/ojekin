@extends('layouts.app')

@section('title', 'Masuk')
@section('body_class', 'login-page')
@section('main_class', 'login-main')

@section('content')
<div class="login-shell">
    {{-- Panel brand (kiri di laptop, header ringkas di HP) --}}
    <aside class="login-hero">
        <a href="{{ url('/') }}" class="login-brand">
            <span class="brand-mark">O</span> Ojekin
        </a>

        <div class="login-hero-text">
            <h2>Ojek cepat,<br>harga jelas di depan.</h2>
            <p>Pesan dalam hitungan detik, pantau driver di peta, dan bayar sesuai estimasi.</p>
        </div>

        <svg class="login-illus" viewBox="0 0 360 220" aria-hidden="true" focusable="false">
            <defs>
                <pattern id="grid" width="30" height="30" patternUnits="userSpaceOnUse">
                    <path d="M30 0H0V30" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="1"/>
                </pattern>
            </defs>
            <rect width="360" height="220" rx="18" fill="rgba(255,255,255,.06)"/>
            <rect width="360" height="220" rx="18" fill="url(#grid)"/>
            <path d="M-10 150 C 80 140, 120 60, 200 80 S 320 40, 370 70" fill="none" stroke="rgba(255,255,255,.14)" stroke-width="14" stroke-linecap="round"/>
            <path id="login-route" d="M60 170 C 110 120, 150 150, 190 105 S 270 60, 300 55" class="route" fill="none"
                  stroke="#ffffff" stroke-width="4" stroke-linecap="round" stroke-dasharray="9 9"/>
            <g transform="translate(60 170)">
                <circle r="14" fill="#ffffff"/><circle r="6" fill="#0b8a4a"/>
            </g>
            <g transform="translate(300 55)">
                <path d="M0 0 C -12 -14 -12 -30 0 -30 C 12 -30 12 -14 0 0 Z" fill="#ffd166"/>
                <circle cy="-20" r="4.5" fill="#076b39"/>
            </g>
            <g class="bike">
                <circle r="17" fill="#ffffff"/>
                <text y="6" text-anchor="middle" font-size="17">🏍️</text>
                <animateMotion dur="6s" repeatCount="indefinite" keyPoints="0;1;1" keyTimes="0;.8;1" calcMode="linear">
                    <mpath href="#login-route"/>
                </animateMotion>
            </g>
        </svg>

        <ul class="login-points" aria-label="Keunggulan Ojekin">
            <li><span>⚡</span> Driver terdekat dalam radius 10 km</li>
            <li><span>💰</span> Harga dihitung sebelum memesan</li>
            <li><span>⭐</span> Driver dengan rating dari penumpang</li>
        </ul>
    </aside>

    {{-- Form --}}
    <section class="login-panel">
        <div class="login-card">
            <h1>Selamat datang 👋</h1>
            <p class="muted">Masuk untuk memesan ojek atau mulai narik.</p>

            @if (session('success'))
                <div class="login-alert ok" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="login-alert" role="alert">{{ session('error') }}</div>
            @endif
            @error('email')
                <div class="login-alert" role="alert">
                    <b>Gagal masuk.</b> {{ $message }}
                </div>
            @enderror

            <form method="POST" action="{{ route('login') }}" class="login-form" id="login-form" novalidate>
                @csrf

                <div class="field">
                    <label for="email">Email</label>
                    <div class="input-wrap @error('email') has-error @enderror">
                        <svg class="input-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v12H4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m4 7 8 6 8-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                               autocomplete="email" placeholder="nama@email.com">
                    </div>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="input-wrap @error('email') has-error @enderror">
                        <svg class="input-ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
                        <input type="password" id="password" name="password" required
                               autocomplete="current-password" placeholder="Password kamu">
                        <button type="button" class="pw-toggle" id="pw-toggle" aria-label="Tampilkan password" aria-pressed="false">Lihat</button>
                    </div>
                    <small class="caps-hint" id="caps-hint" hidden>Caps Lock sedang aktif</small>
                </div>

                <div class="login-row">
                    <label class="remember">
                        <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                        <span>Ingat saya di perangkat ini</span>
                    </label>
                    <a href="{{ route('password.request') }}">Lupa password?</a>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg" id="login-btn">
                    <span class="btn-label">Masuk</span>
                </button>
            </form>

            <p class="login-switch">Belum punya akun? <a href="{{ route('register') }}">Daftar sekarang</a></p>

            @if (config('ojekin.demo_accounts'))
            <div class="demo-panel">
                <div class="demo-head">
                    <b>Coba pakai akun demo</b>
                    <small>klik untuk mengisi otomatis</small>
                </div>
                <div class="demo-grid">
                    <button type="button" class="demo-chip" data-email="penumpang@demo.test">
                        <span class="demo-emoji">🧍</span>
                        <span><b>Penumpang</b><small>penumpang@demo.test</small></span>
                    </button>
                    <button type="button" class="demo-chip" data-email="driver@demo.test">
                        <span class="demo-emoji">🏍️</span>
                        <span><b>Driver</b><small>driver@demo.test</small></span>
                    </button>
                </div>
                <small class="muted">Password keduanya: <code>password</code></small>
            </div>
            @endif
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('login-form');
    const email = document.getElementById('email');
    const pw = document.getElementById('password');
    const toggle = document.getElementById('pw-toggle');
    const btn = document.getElementById('login-btn');
    const caps = document.getElementById('caps-hint');

    // Lihat / sembunyikan password
    toggle.addEventListener('click', () => {
        const show = pw.type === 'password';
        pw.type = show ? 'text' : 'password';
        toggle.textContent = show ? 'Sembunyi' : 'Lihat';
        toggle.setAttribute('aria-pressed', String(show));
        toggle.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
        pw.focus();
    });

    // Peringatan Caps Lock
    const checkCaps = (e) => { if (e.getModifierState) caps.hidden = !e.getModifierState('CapsLock'); };
    pw.addEventListener('keyup', checkCaps);
    pw.addEventListener('keydown', checkCaps);
    pw.addEventListener('blur', () => { caps.hidden = true; });

    // Akun demo: isi otomatis
    document.querySelectorAll('.demo-chip').forEach((chip) => {
        chip.addEventListener('click', () => {
            email.value = chip.dataset.email;
            pw.value = 'password';
            document.querySelectorAll('.demo-chip').forEach(c => c.classList.toggle('selected', c === chip));
            document.querySelectorAll('.input-wrap').forEach(w => w.classList.remove('has-error'));
            btn.focus();
        });
    });

    // Validasi ringan + status memuat
    form.addEventListener('submit', (e) => {
        if (!email.value.trim() || !pw.value) {
            e.preventDefault();
            (email.value.trim() ? pw : email).focus();
            (email.value.trim() ? pw : email).closest('.input-wrap').classList.add('has-error');
            return;
        }
        btn.disabled = true;
        btn.classList.add('loading');
        btn.querySelector('.btn-label').textContent = 'Memeriksa…';
    });
    [email, pw].forEach(i => i.addEventListener('input', () => i.closest('.input-wrap').classList.remove('has-error')));
})();
</script>
@endpush
