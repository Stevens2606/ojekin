<?php

namespace App\Services;

use App\Models\Ride;
use App\Models\User;

/**
 * Pesanan yang terlalu lama mencari driver dibatalkan otomatis, tanpa biaya.
 * Dijalankan scheduler tiap menit, dan juga saat penumpangnya membuka aplikasi
 * supaya tetap benar walau scheduler tidak berjalan (mis. di laptop).
 */
class ExpiredRides
{
    public const REASON = 'Tidak ada driver yang tersedia.';

    /** @return int jumlah pesanan yang dibatalkan */
    public static function cancel(?User $passenger = null): int
    {
        return Ride::expired()
            ->when($passenger, fn ($q) => $q->where('passenger_id', $passenger->id))
            ->limit(500)->get()
            ->filter(fn (Ride $ride) => RideCancellation::cancel($ride, self::REASON, [Ride::SEARCHING], 'system'))
            ->count();
    }
}
