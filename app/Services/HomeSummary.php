<?php

namespace App\Services;

use App\Models\Ride;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Data Beranda penumpang & driver. Dipakai halaman web dan API aplikasi,
 * supaya angka di keduanya selalu sama.
 */
class HomeSummary
{
    /**
     * @return array{activeRide: ?Ride, toRate: ?Ride, recentDest: \Illuminate\Support\Collection, month: array{trips: int, spent: int}}
     */
    public static function passenger(User $user): array
    {
        ExpiredRides::cancel($user);
        $rides = $user->ridesAsPassenger();
        $monthStart = now()->startOfMonth();
        $doneThisMonth = (clone $rides)->where('status', Ride::COMPLETED)->where('completed_at', '>=', $monthStart);

        return [
            'activeRide' => (clone $rides)->active()->with('driver', 'passenger')->latest()->first(),
            'toRate' => (clone $rides)->where('status', Ride::COMPLETED)->whereNotNull('driver_id')
                ->whereNull('rating')->where('completed_at', '>=', now()->subDays(7))
                ->with('driver', 'passenger')->latest('completed_at')->first(),
            // Tujuan terakhir yang berbeda-beda (untuk pesan ulang sekali ketuk)
            'recentDest' => (clone $rides)->whereNotNull('dest_address')->latest()->limit(30)
                ->get(['dest_lat', 'dest_lng', 'dest_address'])
                ->unique('dest_address')->take(4)->values(),
            'month' => [
                'trips' => (clone $doneThisMonth)->count(),
                'spent' => (int) (clone $doneThisMonth)->sum('price'),
            ],
            'balance' => (int) $user->newQuery()->whereKey($user->id)->value('balance'),
        ];
    }

    /**
     * @return array{rating: array, activeRide: ?Ride, today: array, week: array, recent: \Illuminate\Support\Collection}
     */
    public static function driver(User $driver): array
    {
        $done = $driver->ridesAsDriver()->where('status', Ride::COMPLETED);
        $today = now()->startOfDay();
        $week = now()->startOfWeek();
        $doneToday = (clone $done)->where('completed_at', '>=', $today);
        // Pendapatan bersih (setelah komisi). Pesanan lama sebelum ada komisi memakai harga penuh.
        $net = DB::raw('CASE WHEN driver_earning > 0 THEN driver_earning ELSE price END');

        return [
            'rating' => $driver->ratingSummary(),
            'activeRide' => $driver->ridesAsDriver()->active()->with('driver', 'passenger')->latest()->first(),
            'today' => [
                'trips' => (clone $doneToday)->count(),
                'earnings' => (int) (clone $doneToday)->sum($net),
                'km' => round((float) (clone $doneToday)->sum('distance_km'), 1),
            ],
            'week' => [
                'trips' => (clone $done)->where('completed_at', '>=', $week)->count(),
                'earnings' => (int) (clone $done)->where('completed_at', '>=', $week)->sum($net),
            ],
            'balance' => (int) $driver->newQuery()->whereKey($driver->id)->value('balance'),
            'recent' => (clone $done)->with('passenger')->latest('completed_at')->limit(3)->get(),
        ];
    }
}
