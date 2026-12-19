<?php

namespace App\Services;

use App\Models\Ride;
use App\Models\User;
use App\Services\Payment\RidePayment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Penugasan driver otomatis. Pesanan ditawarkan ke satu driver terdekat dulu; kalau tidak
 * diterima sampai batas waktu, pindah ke driver berikutnya yang belum pernah ditawari.
 * Setelah semua driver di sekitar ditawari, pesanan dibuka untuk semua driver.
 *
 * Giliran dimajukan scheduler, dan juga saat driver / penumpang mengambil data terbaru,
 * supaya tetap berjalan walau scheduler tidak menyala (mis. di laptop).
 */
class RideDispatcher
{
    /** Radius pencarian driver & pesanan (km, garis lurus). */
    public const RADIUS_KM = 10;

    public const LOCK = 'ojekin-penawaran-berjalan';

    private const LOCK_SECONDS = 10;

    /** Majukan semua pesanan yang tawarannya sudah habis atau masih menunggu giliran. */
    public static function advanceAll(): void
    {
        $due = Ride::open()->where('open_to_all', false)
            ->where(fn ($q) => $q->whereNull('offer_expires_at')->orWhere('offer_expires_at', '<=', now()))
            ->oldest()->limit(50);

        if (! (clone $due)->exists()) {
            return;
        }

        // Satu proses saja pada satu waktu, supaya dua pesanan tidak jatuh ke driver yang sama.
        // Proses lain tidak menunggu: giliran dicoba lagi pada panggilan berikutnya.
        Cache::lock(self::LOCK, self::LOCK_SECONDS)->get(
            fn () => $due->get()->each(fn (Ride $ride) => self::advance($ride))
        );
    }

    /** Tawarkan ke driver berikutnya, atau buka untuk semua kalau sudah tidak ada. */
    public static function advance(Ride $ride): void
    {
        $candidates = self::candidates($ride);
        if ($candidates->isEmpty()) {
            self::claimTurn($ride, ['open_to_all' => true, 'offered_driver_id' => null, 'offer_expires_at' => null]);

            return;
        }

        // Driver yang sedang melihat tawaran lain dilewati dulu. Kalau semuanya begitu, tunggu giliran.
        $occupied = Ride::where('status', Ride::SEARCHING)->where('offer_expires_at', '>', now())->pluck('offered_driver_id');
        $driver = $candidates->whereNotIn('id', $occupied)->first();
        if (! $driver) {
            return;
        }

        DB::transaction(function () use ($ride, $driver) {
            $won = self::claimTurn($ride, [
                'offered_driver_id' => $driver->id,
                'offer_expires_at' => now()->addSeconds(config('ojekin.dispatch.offer_seconds')),
            ]);
            if ($won) {
                $ride->offers()->create(['driver_id' => $driver->id]);
            }
        });
    }

    /**
     * Ubah giliran hanya kalau belum diubah proses lain sejak $ride dibaca,
     * jadi dua proses bersamaan tidak memindahkan giliran dua kali.
     *
     * @param  array<string, mixed>  $turn
     */
    private static function claimTurn(Ride $ride, array $turn): bool
    {
        return Ride::whereKey($ride->id)
            ->where('status', Ride::SEARCHING)
            ->where('open_to_all', false)
            ->where('offered_driver_id', $ride->offered_driver_id)
            ->where(fn ($q) => $q->whereNull('offer_expires_at')->orWhere('offer_expires_at', '<=', now()))
            ->update($turn + ['updated_at' => now()]) === 1;
    }

    /**
     * Driver yang boleh ditawari pesanan ini dan belum pernah ditawari, dari yang paling dekat.
     *
     * @return Collection<int, User>
     */
    private static function candidates(Ride $ride): Collection
    {
        $distance = fn (User $d) => FareCalculator::haversine($d->lat, $d->lng, $ride->pickup_lat, $ride->pickup_lng);

        return User::availableDrivers()
            ->where('status', User::STATUS_ACTIVE)
            ->where('is_demo', (bool) $ride->passenger->is_demo)
            ->whereNotNull('lat')->whereNotNull('lng')
            ->when($ride->payment_method !== RidePayment::WALLET, fn ($q) => $q->where('balance', '>=', -RidePayment::maxDriverDebt()))
            ->whereDoesntHave('ridesAsDriver', fn ($q) => $q->active())
            ->whereNotIn('id', $ride->offers()->select('driver_id'))
            ->get(['id', 'lat', 'lng'])
            ->filter(fn (User $d) => $distance($d) <= self::RADIUS_KM)
            ->sortBy($distance)
            ->values();
    }
}
