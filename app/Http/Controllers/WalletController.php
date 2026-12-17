<?php

namespace App\Http\Controllers;

use App\Models\Topup;
use App\Models\User;
use App\Services\Payment\Midtrans;
use App\Services\Payment\RidePayment;
use App\Services\Payment\TopupService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Saldo OjekinPay: lihat saldo & riwayat, isi saldo, cek status pembayaran. Dipakai web & API. */
class WalletController extends Controller
{
    /** Halaman web /saldo. */
    public function index(Request $request)
    {
        $user = $request->user();

        // Kembali dari halaman Midtrans (?topup=ID): langsung cek status pembayarannya.
        $returned = null;
        if ($id = $request->integer('topup')) {
            $topup = Topup::where('user_id', $user->id)->find($id);
            if ($topup) {
                $returned = $this->refresh($topup)->toClientArray();
            }
        }

        return view('wallet.index', [
            'summary' => $this->summary($user->fresh()),
            'returned' => $returned,
            'snapJs' => Midtrans::configured() ? Midtrans::snapJsUrl() : null,
            'clientKey' => Midtrans::clientKey(),
        ]);
    }

    /** JSON: saldo + riwayat (web memakai ini untuk menyegarkan, aplikasi untuk layar Saldo). */
    public function show(Request $request)
    {
        return response()->json($this->summary($request->user()->fresh()));
    }

    public function topup(Request $request)
    {
        $user = $request->user();
        abort_if($user->isAdmin(), 403);

        $min = (int) config('ojekin.payment.topup_min');
        $max = (int) config('ojekin.payment.topup_max');
        $data = $request->validate([
            'amount' => ['required', 'integer', "min:$min", "max:$max"],
            'method' => ['required', 'in:midtrans,demo'],
        ], [
            'amount.min' => 'Minimal isi saldo '.Money::rupiah($min).'.',
            'amount.max' => 'Maksimal isi saldo '.Money::rupiah($max).'.',
        ]);

        if ($data['method'] === 'demo') {
            if (! config('ojekin.simulation')) {
                return response()->json(['message' => 'Isi saldo demo sedang dimatikan.'], 403);
            }
            $topup = TopupService::markPaid(TopupService::create($user, $data['amount'], 'demo'), 'demo');

            return response()->json(['topup' => $topup->toClientArray()] + $this->summary($user->fresh()));
        }

        if (! Midtrans::configured()) {
            return response()->json(['message' => 'Midtrans belum diatur. Isi MIDTRANS_SERVER_KEY dan MIDTRANS_CLIENT_KEY di .env.'], 503);
        }

        $topup = TopupService::create($user, $data['amount'], 'midtrans');
        try {
            $snap = Midtrans::createSnap($topup, $user);
        } catch (Throwable $e) {
            $topup->update(['status' => Topup::FAILED]);
            Log::warning('Midtrans gagal', ['order' => $topup->order_id, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Gagal menghubungi Midtrans: '.$e->getMessage()], 502);
        }
        $topup->update(['snap_token' => $snap['token'], 'redirect_url' => $snap['redirect_url']]);

        return response()->json(['topup' => $topup->fresh()->toClientArray()] + $this->summary($user->fresh()), 201);
    }

    /** Cek status pembayaran ke Midtrans (setelah penumpang kembali dari halaman bayar). */
    public function check(Request $request, Topup $topup)
    {
        abort_unless($topup->user_id === $request->user()->id, 404);
        $topup = $this->refresh($topup);

        return response()->json(['topup' => $topup->toClientArray()] + $this->summary($request->user()->fresh()));
    }

    /** Notifikasi dari Midtrans (butuh URL publik, mis. lewat tunnel). */
    public function notify(Request $request)
    {
        $payload = $request->all();
        if (! Midtrans::configured() || ! Midtrans::validSignature($payload)) {
            return response()->json(['message' => 'Tanda tangan tidak valid.'], 403);
        }
        $topup = Topup::where('order_id', $payload['order_id'] ?? '')->first();
        if ($topup) {
            TopupService::applyMidtransStatus($topup, $payload);
        }

        return response()->json(['ok' => true]);
    }

    private function refresh(Topup $topup): Topup
    {
        if ($topup->status !== Topup::PENDING || $topup->method !== 'midtrans' || ! Midtrans::configured()) {
            return $topup;
        }
        try {
            return TopupService::applyMidtransStatus($topup, Midtrans::status($topup->order_id));
        } catch (Throwable $e) {
            // 404 = belum dibayar / belum memilih metode; biarkan tetap menunggu.
            return $topup;
        }
    }

    private function summary(User $user): array
    {
        $transactions = $user->walletTransactions()->latest('id')->limit(30)->get();
        $pending = Topup::where('user_id', $user->id)->where('status', Topup::PENDING)
            ->where('method', 'midtrans')->where('created_at', '>=', now()->subDay())->latest('id')->get();

        $data = [
            'balance' => (int) $user->balance,
            'balance_label' => Money::rupiah((int) $user->balance),
            'transactions' => $transactions->map->toClientArray()->values(),
            'pending_topups' => $pending->map->toClientArray()->values(),
            'midtrans' => Midtrans::configured(),
            'midtrans_client_key' => Midtrans::clientKey(),
            'midtrans_production' => Midtrans::production(),
            'demo' => (bool) config('ojekin.simulation'),
            'topup_min' => (int) config('ojekin.payment.topup_min'),
            'topup_max' => (int) config('ojekin.payment.topup_max'),
            'quick_amounts' => [20000, 50000, 100000, 200000],
        ];

        if ($user->isDriver()) {
            $today = $user->ridesAsDriver()->where('status', 'completed')->where('completed_at', '>=', now()->startOfDay());
            $data['driver'] = [
                'commission_percent' => RidePayment::commissionPercent(),
                'today_earning' => (int) (clone $today)->sum('driver_earning'),
                'today_earning_label' => Money::rupiah((int) (clone $today)->sum('driver_earning')),
                'today_commission_label' => Money::rupiah((int) (clone $today)->sum('commission')),
                'today_trips' => (clone $today)->count(),
            ];
        }

        return $data;
    }
}
