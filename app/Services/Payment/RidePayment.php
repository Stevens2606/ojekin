<?php

namespace App\Services\Payment;

use App\Models\Ride;
use App\Models\User;
use App\Support\Money;

/**
 * Aturan uang untuk satu pesanan.
 *
 * - OjekinPay: harga ditahan (dipotong) dari saldo saat memesan, dikembalikan kalau batal.
 * - Selesai:   komisi aplikasi dihitung dari tarif perjalanan (tanpa biaya batal sebelumnya).
 *              OjekinPay -> saldo driver bertambah (tarif - komisi).
 *              Tunai     -> driver memegang uang, jadi komisi (+ biaya batal yang ikut ditagih)
 *                           dipotong dari saldo driver.
 * - Batal:     biaya batal (kalau ada) & biaya batal lama (extra_fee) tetap jadi tagihan.
 */
class RidePayment
{
    public const CASH = 'cash';
    public const WALLET = 'wallet';

    public const LABELS = [self::CASH => 'Tunai', self::WALLET => 'OjekinPay'];

    public static function commissionPercent(): int
    {
        return (int) config('ojekin.payment.commission_percent', 10);
    }

    public static function maxDriverDebt(): int
    {
        return (int) config('ojekin.payment.driver_max_debt');
    }

    /** Komisi pesanan tunai yang belum disetor driver sudah melewati batas. */
    public static function debtExceeded(int $balance): bool
    {
        return $balance < -self::maxDriverDebt();
    }

    /** Komisi dari tarif perjalanan, dibulatkan ke Rp 100. */
    public static function commissionFor(int $fare): int
    {
        return (int) (round($fare * self::commissionPercent() / 100 / 100) * 100);
    }

    /** Dipanggil saat memesan dengan OjekinPay (di dalam transaksi). */
    public static function hold(Ride $ride): void
    {
        if ($ride->payment_method !== self::WALLET) {
            return;
        }
        Wallet::post($ride->passenger_id, -$ride->price, 'ride_payment', "Bayar pesanan #{$ride->id}", $ride->id);
        $ride->forceFill(['paid_at' => now()])->save();
    }

    /** Dipanggil sekali saat perjalanan selesai (di dalam transaksi). */
    public static function settleCompleted(Ride $ride): void
    {
        $fare = $ride->price - $ride->extra_fee;
        $commission = self::commissionFor($fare);
        $earning = $fare - $commission;

        if ($ride->payment_method === self::WALLET) {
            Wallet::post($ride->driver_id, $earning, 'ride_income',
                "Pendapatan pesanan #{$ride->id} (".Money::rupiah($fare)." - komisi ".self::commissionPercent()."%)", $ride->id);
        } else {
            $owed = $commission + $ride->extra_fee;
            if ($owed > 0) {
                $desc = "Komisi ".self::commissionPercent()."% pesanan tunai #{$ride->id}";
                if ($ride->extra_fee > 0) {
                    $desc .= ' + biaya batal penumpang '.Money::rupiah($ride->extra_fee).' yang ikut kamu tagih';
                }
                Wallet::post($ride->driver_id, -$owed, 'commission', $desc, $ride->id);
            }
        }

        $ride->forceFill([
            'commission' => $commission,
            'driver_earning' => $earning,
            'paid_at' => $ride->paid_at ?? now(),
        ])->save();
    }

    /** Dipanggil sekali saat pesanan dibatalkan (siapa pun yang membatalkan, di dalam transaksi). */
    public static function settleCancelled(Ride $ride, int $fee): void
    {
        if ($ride->payment_method === self::WALLET && $ride->paid_at) {
            // Biaya batal lama sudah terbayar lewat saldo; tarif dikembalikan dikurangi biaya batal baru.
            $refund = max(0, $ride->price - $ride->extra_fee - $fee);
            if ($refund > 0) {
                $desc = "Pengembalian pesanan #{$ride->id}";
                if ($fee > 0) {
                    $desc .= ' (dipotong biaya pembatalan '.Money::rupiah($fee).')';
                }
                Wallet::post($ride->passenger_id, $refund, 'refund', $desc, $ride->id);
            }

            return;
        }

        // Tunai: biaya batal baru + biaya batal lama yang belum jadi dibayar ditagih di pesanan berikutnya.
        $due = $fee + $ride->extra_fee;
        if ($due > 0) {
            User::whereKey($ride->passenger_id)->increment('cancel_fee_due', $due);
        }
    }
}
