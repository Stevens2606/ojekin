<?php

namespace App\Services;

use App\Models\Ride;
use App\Models\User;
use App\Services\Payment\RidePayment;
use Illuminate\Support\Facades\DB;

/** Pembatalan pesanan oleh admin atau sistem: tanpa biaya, saldo OjekinPay dikembalikan. */
class RideCancellation
{
    /**
     * Mengembalikan false kalau status pesanan sudah di luar $statuses (mis. sudah selesai / dibatalkan).
     *
     * @param  list<string>  $statuses
     * @param  string  $by  'admin' atau 'system'
     */
    public static function cancel(Ride $ride, string $reason, array $statuses = Ride::ACTIVE_STATUSES, string $by = 'admin'): bool
    {
        return DB::transaction(function () use ($ride, $reason, $statuses, $by) {
            $updated = Ride::whereKey($ride->id)
                ->whereIn('status', $statuses)
                ->update([
                    'status' => Ride::CANCELLED,
                    'cancelled_by' => $by,
                    'cancel_reason' => $reason,
                    'cancelled_at' => now(),
                    'updated_at' => now(),
                ]) === 1;

            if ($updated) {
                RidePayment::settleCancelled(Ride::find($ride->id), 0);
            }

            return $updated;
        });
    }

    /**
     * Batalkan pesanan berjalan milik akun yang diblokir supaya lawan jalannya tidak terjebak.
     * Penumpang yang sudah dijemput dibiarkan: driver masih bisa menyelesaikan & dibayar.
     *
     * @return int jumlah pesanan yang dibatalkan
     */
    public static function cancelForSuspended(User $user): int
    {
        [$rides, $statuses, $reason] = $user->isDriver()
            ? [$user->ridesAsDriver(), [Ride::ACCEPTED, Ride::PICKED_UP], 'Driver tidak bisa melanjutkan perjalanan.']
            : [$user->ridesAsPassenger(), [Ride::SEARCHING, Ride::ACCEPTED], 'Akun penumpang tidak aktif.'];

        return $rides->whereIn('status', $statuses)->get()
            ->filter(fn (Ride $ride) => self::cancel($ride, $reason, $statuses))
            ->count();
    }
}
