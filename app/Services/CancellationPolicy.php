<?php

namespace App\Services;

use App\Models\Ride;

/**
 * Aturan pembatalan oleh penumpang (lihat config/ojekin.php → cancel).
 */
class CancellationPolicy
{
    /** Alasan yang bisa dipilih penumpang. */
    public const PASSENGER_REASONS = [
        'driver_late' => 'Driver terlalu lama',
        'wrong_pickup' => 'Salah titik jemput',
        'change_plan' => 'Berubah rencana',
        'driver_asked' => 'Driver minta dibatalkan',
        'other' => 'Lainnya',
    ];

    public const NO_SHOW = 'Penumpang tidak datang';

    public static function fee(): int
    {
        return (int) config('ojekin.cancel.fee', 5000);
    }

    /**
     * Apakah penumpang bisa membatalkan sekarang, gratis atau tidak, dan kenapa.
     *
     * @return array{allowed: bool, free: bool, fee: int, reason: string, free_until: ?string}
     */
    public static function forPassenger(Ride $ride): array
    {
        if (! in_array($ride->status, [Ride::SEARCHING, Ride::ACCEPTED], true)) {
            return ['allowed' => false, 'free' => false, 'fee' => 0, 'reason' => 'Pesanan tidak bisa dibatalkan lagi.', 'free_until' => null];
        }

        if ($ride->status === Ride::SEARCHING) {
            return self::free('Belum ada driver, pembatalan gratis.');
        }

        $freeUntil = $ride->accepted_at?->copy()->addMinutes((int) config('ojekin.cancel.free_minutes', 2));
        if ($freeUntil && now()->lt($freeUntil) && ! $ride->arrived_at) {
            return self::free('Masih dalam '.config('ojekin.cancel.free_minutes').' menit pertama, pembatalan gratis.', $freeUntil->toIso8601String());
        }

        if (self::driverIsLate($ride)) {
            return self::free('Driver terlambat dari perkiraan, pembatalan gratis.');
        }

        $fee = self::fee();
        $why = $ride->arrived_at
            ? 'Driver sudah tiba di titik jemput.'
            : 'Driver sudah dalam perjalanan ke lokasimu.';

        return [
            'allowed' => true,
            'free' => false,
            'fee' => $fee,
            'reason' => $why.' Membatalkan sekarang dikenai biaya Rp '.number_format($fee, 0, ',', '.')
                .($ride->payment_method === 'wallet' ? ' yang dipotong dari saldo OjekinPay; sisanya dikembalikan.' : ' yang ditambahkan ke pesanan berikutnya.'),
            'free_until' => null,
        ];
    }

    /** Driver belum tiba padahal sudah lewat perkiraan + toleransi. */
    public static function driverIsLate(Ride $ride): bool
    {
        return $ride->status === Ride::ACCEPTED
            && ! $ride->arrived_at
            && $ride->pickup_eta_at
            && now()->gt($ride->pickup_eta_at->copy()->addMinutes((int) config('ojekin.cancel.late_grace_minutes', 5)));
    }

    /** Detik tersisa sebelum driver boleh membatalkan "penumpang tidak datang". */
    public static function waitSecondsLeft(Ride $ride): ?int
    {
        if ($ride->status !== Ride::ACCEPTED || ! $ride->arrived_at) {
            return null;
        }
        $until = $ride->arrived_at->copy()->addMinutes((int) config('ojekin.cancel.wait_minutes', 5));

        return max(0, (int) now()->diffInSeconds($until, false));
    }

    private static function free(string $reason, ?string $until = null): array
    {
        return ['allowed' => true, 'free' => true, 'fee' => 0, 'reason' => $reason, 'free_until' => $until];
    }
}
