@extends('layouts.app')

@section('title', 'Saldo OjekinPay')

@php
    $me = auth()->user();
    $isDriver = $me->isDriver();
@endphp

@section('content')
<div class="wallet-page">
    <section class="wallet-hero {{ $summary['balance'] < 0 ? 'minus' : '' }}">
        <small>Saldo OjekinPay</small>
        <b id="wallet-balance">{{ $summary['balance_label'] }}</b>
        @if ($isDriver)
            <span>Pendapatan pesanan OjekinPay masuk ke sini. Komisi {{ $summary['driver']['commission_percent'] }}% pesanan tunai dipotong dari saldo ini.</span>
        @else
            <span>Pakai saat memesan supaya tidak perlu menyiapkan uang tunai.</span>
        @endif
    </section>

    @if ($isDriver && $summary['balance'] < 0)
        <div class="login-alert" id="wallet-minus">Saldomu minus karena komisi pesanan tunai belum disetor. Isi saldo untuk melunasinya. Kalau minusnya lebih dari {{ \App\Support\Money::rupiah(\App\Services\Payment\RidePayment::maxDriverDebt()) }}, kamu tidak bisa menerima pesanan tunai.</div>
    @endif

    @if ($isDriver)
        <div class="mini-cards three wallet-stats">
            <div class="mini-card accent"><small>Pendapatan bersih hari ini</small><b>{{ $summary['driver']['today_earning_label'] }}</b></div>
            <div class="mini-card"><small>Komisi hari ini</small><b>{{ $summary['driver']['today_commission_label'] }}</b></div>
            <div class="mini-card"><small>Perjalanan</small><b>{{ $summary['driver']['today_trips'] }}</b></div>
        </div>
    @endif

    <section class="wallet-card">
        <h2>Isi saldo</h2>
        <div class="amount-chips" id="amount-chips">
            @foreach ($summary['quick_amounts'] as $amt)
                <button type="button" class="chip-amount {{ $loop->index === 1 ? 'active' : '' }}" data-amount="{{ $amt }}">{{ \App\Support\Money::rupiah($amt) }}</button>
            @endforeach
        </div>
        <label class="amount-input">
            <span>Rp</span>
            <input type="number" id="topup-amount" inputmode="numeric" min="{{ $summary['topup_min'] }}" max="{{ $summary['topup_max'] }}" step="1000" value="50000">
        </label>
        <small class="muted">Minimal {{ \App\Support\Money::rupiah($summary['topup_min']) }}, maksimal {{ \App\Support\Money::rupiah($summary['topup_max']) }}.</small>

        <div class="topup-actions">
            <button type="button" class="btn btn-primary btn-block" id="btn-midtrans" @disabled(! $summary['midtrans'])>
                Bayar lewat Midtrans <small>QRIS · GoPay · Transfer bank · Kartu</small>
            </button>
            @unless ($summary['midtrans'])
                <small class="muted">Midtrans belum diatur: isi <code>MIDTRANS_SERVER_KEY</code> & <code>MIDTRANS_CLIENT_KEY</code> di <code>.env</code>.</small>
            @elseif (! $summary['midtrans_production'])
                <small class="muted">Mode <b>sandbox</b>: uang bohongan. Bayar QRIS/GoPay lewat simulator Midtrans.</small>
            @endunless
            @if ($summary['demo'])
                <button type="button" class="btn btn-block" id="btn-demo">🧪 Isi saldo demo (tanpa bayar)</button>
            @endif
        </div>
    </section>

    <section class="wallet-card" id="pending-wrap" @if (empty($summary['pending_topups']) || count($summary['pending_topups']) === 0) hidden @endif>
        <h2>Menunggu pembayaran</h2>
        <ul class="tx-list" id="pending-list"></ul>
    </section>

    <section class="wallet-card">
        <h2>Riwayat saldo</h2>
        <ul class="tx-list" id="tx-list"></ul>
    </section>
</div>
@endsection

@push('scripts')
@if ($snapJs)
    <script src="{{ $snapJs }}" data-client-key="{{ $clientKey }}"></script>
@endif
<script>
    window.OJEKIN_WALLET = {
        summary: @json($summary),
        returned: @json($returned),
        urls: {
            data: @json(route('wallet.show')),
            topup: @json(route('wallet.topup')),
            check: @json(url('/saldo/isi/__ID__/cek')),
        },
    };
</script>
<script src="{{ \App\Support\Asset::url('js/wallet.js') }}"></script>
@endpush
