<?php

namespace App\Services\Payment;

use App\Models\Topup;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TopupService
{
    public static function create(User $user, int $amount, string $method): Topup
    {
        return Topup::create([
            'user_id' => $user->id,
            'order_id' => 'OJK-TOPUP-'.$user->id.'-'.now()->format('ymdHis').'-'.Str::upper(Str::random(4)),
            'amount' => $amount,
            'method' => $method,
            'status' => Topup::PENDING,
        ]);
    }

    /** Tandai berhasil & tambah saldo. Aman dipanggil berkali-kali (notifikasi + cek status). */
    public static function markPaid(Topup $topup, ?string $paymentType = null): Topup
    {
        DB::transaction(function () use ($topup, $paymentType) {
            $locked = Topup::whereKey($topup->id)->lockForUpdate()->first();
            if ($locked->status === Topup::PAID) {
                return;
            }
            $locked->update(['status' => Topup::PAID, 'paid_at' => now(), 'payment_type' => $paymentType ?? $locked->payment_type]);
            $via = $locked->method === 'demo' ? 'saldo demo' : ($paymentType ? str_replace('_', ' ', $paymentType) : 'Midtrans');
            Wallet::post($locked->user_id, $locked->amount, 'topup',
                'Isi saldo '.Money::rupiah($locked->amount).' via '.$via, null, $locked->id);
        });

        return $topup->fresh();
    }

    /**
     * Terapkan status dari Midtrans (hasil cek status atau isi notifikasi).
     */
    public static function applyMidtransStatus(Topup $topup, array $s): Topup
    {
        // Jumlah harus sama persis dengan yang kita minta.
        if (isset($s['gross_amount']) && (int) round((float) $s['gross_amount']) !== $topup->amount) {
            return $topup;
        }

        $status = $s['transaction_status'] ?? null;
        $fraud = $s['fraud_status'] ?? 'accept';
        $type = $s['payment_type'] ?? null;

        if ($status === 'settlement' || ($status === 'capture' && $fraud === 'accept')) {
            return self::markPaid($topup, $type);
        }
        if (in_array($status, ['deny', 'cancel', 'expire', 'failure'], true) && $topup->status === Topup::PENDING) {
            $topup->update(['status' => Topup::FAILED, 'payment_type' => $type]);
        }

        return $topup->fresh();
    }
}
