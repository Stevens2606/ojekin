<?php

namespace App\Http\Controllers;

use App\Models\Ride;
use App\Models\User;
use App\Services\CancellationPolicy;
use App\Services\FareCalculator;
use App\Services\HomeSummary;
use App\Services\Payment\RidePayment;
use App\Services\Payment\Wallet;
use App\Services\RideDispatcher;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DriverController extends Controller
{
    /** Jarak maksimal ke titik jemput untuk "sudah sampai" & "sudah dijemput" (km). */
    private const PICKUP_RADIUS_KM = 0.5;

    /** Jarak maksimal ke tujuan untuk menyelesaikan; lebih longgar karena penumpang bisa turun sedikit sebelum titiknya (km). */
    private const DEST_RADIUS_KM = 1;

    /** Beranda driver: status, pendapatan, pesanan masuk. */
    public function home(Request $request)
    {
        $driver = $request->user();

        return view('driver.home', ['driver' => $driver] + HomeSummary::driver($driver));
    }

    /** Peta kerja driver (GPS, pesanan terdekat, pesanan aktif). */
    public function dashboard(Request $request)
    {
        $driver = $request->user();

        return view('driver.dashboard', [
            'driver' => [
                'name' => $driver->name,
                'vehicle_plate' => $driver->vehicle_plate,
                'is_online' => $driver->is_online,
                'lat' => $driver->lat,
                'lng' => $driver->lng,
                'rating' => $driver->ratingSummary(),
            ],
            'activeRide' => $this->activeRide($driver)?->toClientArray(),
        ]);
    }

    /** Tombol online / offline. */
    public function toggleOnline(Request $request)
    {
        $data = $request->validate(['online' => ['required', 'boolean']]);
        $driver = $request->user();

        if ($data['online'] && ! $driver->isActive()) {
            return response()->json(['message' => $driver->isPending()
                ? 'Akunmu masih menunggu verifikasi admin. Kamu bisa online setelah disetujui.'
                : 'Akunmu tidak aktif.'], 403);
        }
        if (! $data['online'] && $this->activeRide($driver)) {
            return response()->json(['message' => 'Selesaikan pesanan yang berjalan dulu sebelum offline.'], 409);
        }

        $driver->update(['is_online' => $data['online']]);

        return response()->json(['is_online' => $driver->is_online]);
    }

    /** Lokasi GPS dikirim browser tiap 5 detik (atau saat klik peta di mode simulasi). */
    public function updateLocation(Request $request)
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $request->user()->update([
            'lat' => (float) $data['lat'],
            'lng' => (float) $data['lng'],
            'location_updated_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    /**
     * Dipanggil tiap 3 detik: pesanan aktif milik driver, atau daftar pesanan
     * terdekat yang masih mencari driver.
     */
    public function feed(Request $request)
    {
        RideDispatcher::advanceAll();
        $driver = $request->user();
        $active = $this->activeRide($driver);

        if ($active) {
            return response()->json(['active' => $active->toClientArray(), 'nearby' => [], 'location_stale' => false]);
        }

        return response()->json([
            'active' => null,
            'nearby' => $driver->is_online && $driver->hasFreshLocation() ? $this->nearbyRides($driver) : [],
            'location_stale' => ! $driver->hasFreshLocation(),
        ]);
    }

    /**
     * Terima pesanan. Aman untuk dua driver yang menekan bersamaan:
     * UPDATE ... WHERE status = 'searching' AND driver_id IS NULL
     * hanya akan berhasil untuk SATU driver (database yang menjamin).
     */
    public function accept(Request $request, Ride $ride)
    {
        $driver = $request->user();

        if (! $driver->isActive()) {
            return response()->json(['message' => 'Akunmu belum diverifikasi admin.'], 403);
        }
        if (! $driver->is_online) {
            return response()->json(['message' => 'Kamu harus online untuk menerima pesanan.'], 409);
        }
        if ($this->activeRide($driver)) {
            return response()->json(['message' => 'Selesaikan pesanan yang berjalan dulu.'], 409);
        }
        if ($driver->lat !== null && ! $driver->hasFreshLocation()) {
            return response()->json(['message' => 'Posisimu sudah lama tidak diperbarui. Nyalakan GPS dulu.'], 422);
        }
        if ($ride->status === Ride::SEARCHING
            && $tooFar = $this->tooFarFrom($driver, $ride->pickup_lat, $ride->pickup_lng, RideDispatcher::RADIUS_KM, 'titik jemput')) {
            return $tooFar;
        }

        $balance = Wallet::balance($driver->id);
        if ($ride->payment_method !== RidePayment::WALLET && RidePayment::debtExceeded($balance)) {
            return response()->json(['message' => 'Saldomu minus '.Money::rupiah(-$balance).', melewati batas '
                .Money::rupiah(RidePayment::maxDriverDebt()).'. Isi saldo dulu untuk menerima pesanan tunai.'], 422);
        }

        $won = DB::transaction(function () use ($ride, $driver) {
            // Cek ulang dengan baris terkunci: admin bisa saja memblokir driver di saat yang sama.
            if (! User::whereKey($driver->id)->lockForUpdate()->first()?->isActive()) {
                return false;
            }

            return Ride::whereKey($ride->id)->acceptableBy($driver)
                ->whereNull('driver_id')
                ->update([
                    'driver_id' => $driver->id,
                    'status' => Ride::ACCEPTED,
                    'accepted_at' => now(),
                    'pickup_eta_at' => $this->pickupEta($driver, $ride),
                    'updated_at' => now(),
                ]) === 1;
        });

        if (! $won) {
            $open = Ride::whereKey($ride->id)->open()->first();

            return response()->json(['message' => match (true) {
                $open === null => 'Yah, pesanan ini sudah diambil driver lain atau dibatalkan.',
                $open->offers()->where('driver_id', $driver->id)->exists() => 'Waktu tawaranmu sudah habis. Pesanan diteruskan ke driver lain.',
                default => 'Pesanan ini sedang ditawarkan ke driver lain.',
            }], 409);
        }

        return response()->json(['active' => $ride->fresh(['driver', 'passenger'])->toClientArray()]);
    }

    /** Penumpang sudah dijemput. */
    public function pickup(Request $request, Ride $ride)
    {
        if ($this->ownsRideIn($request->user(), $ride, Ride::ACCEPTED)
            && $tooFar = $this->tooFarFrom($request->user(), $ride->pickup_lat, $ride->pickup_lng, self::PICKUP_RADIUS_KM, 'titik jemput')) {
            return $tooFar;
        }

        return $this->advance($request, $ride, Ride::ACCEPTED, Ride::PICKED_UP, 'picked_up_at');
    }

    /** Driver sudah sampai di titik jemput (mulai hitung waktu tunggu). */
    public function arrive(Request $request, Ride $ride)
    {
        $driver = $request->user();

        if ($this->ownsRideIn($driver, $ride, Ride::ACCEPTED)
            && $tooFar = $this->tooFarFrom($driver, $ride->pickup_lat, $ride->pickup_lng, self::PICKUP_RADIUS_KM, 'titik jemput')) {
            return $tooFar;
        }

        $updated = Ride::whereKey($ride->id)
            ->where('driver_id', $driver->id)
            ->where('status', Ride::ACCEPTED)
            ->whereNull('arrived_at')
            ->update(['arrived_at' => now(), 'updated_at' => now()]);

        if (! $updated) {
            return response()->json(['message' => 'Status pesanan tidak bisa diubah.'], 409);
        }

        return response()->json(['active' => $ride->fresh(['driver', 'passenger'])->toClientArray()]);
    }

    /**
     * Batalkan karena penumpang tidak datang, setelah menunggu sesuai aturan.
     * Driver tidak kena sanksi; penumpang dikenai biaya pembatalan.
     */
    public function noShow(Request $request, Ride $ride)
    {
        $driver = $request->user();
        abort_unless($ride->driver_id === $driver->id, 404);

        $left = CancellationPolicy::waitSecondsLeft($ride);
        if ($left === null) {
            return response()->json(['message' => 'Tandai "sudah sampai" di titik jemput dulu.'], 409);
        }
        if ($left > 0) {
            return response()->json(['message' => 'Tunggu penumpang '.ceil($left / 60).' menit lagi sebelum membatalkan.'], 409);
        }

        $fee = CancellationPolicy::fee();
        $updated = DB::transaction(function () use ($ride, $driver, $fee) {
            $n = Ride::whereKey($ride->id)
                ->where('driver_id', $driver->id)
                ->where('status', Ride::ACCEPTED)
                ->update([
                    'status' => Ride::CANCELLED,
                    'cancelled_by' => 'driver',
                    'cancel_reason' => CancellationPolicy::NO_SHOW,
                    'cancel_fee' => $fee,
                    'cancelled_at' => now(),
                    'updated_at' => now(),
                ]);
            if ($n) {
                RidePayment::settleCancelled(Ride::find($ride->id), $fee);
            }

            return $n;
        });

        if (! $updated) {
            return response()->json(['message' => 'Pesanan tidak bisa dibatalkan.'], 409);
        }

        return response()->json(['active' => null, 'message' => 'Pesanan dibatalkan: penumpang tidak datang.']);
    }

    /** Perkiraan driver tiba di titik jemput (garis lurus × 1,3 dengan ±25 km/jam, min. 2 menit). */
    private function pickupEta(User $driver, Ride $ride): ?\Illuminate\Support\Carbon
    {
        if ($driver->lat === null || $driver->lng === null) {
            return null;
        }
        $km = FareCalculator::haversine($driver->lat, $driver->lng, $ride->pickup_lat, $ride->pickup_lng) * FareCalculator::ROAD_FACTOR;

        return now()->addMinutes(max(2, (int) ceil($km / 25 * 60)));
    }

    /** Perjalanan selesai. */
    public function complete(Request $request, Ride $ride)
    {
        if ($this->ownsRideIn($request->user(), $ride, Ride::PICKED_UP) && ! $this->tripTimeElapsed($ride)
            && $tooFar = $this->tooFarFrom($request->user(), $ride->dest_lat, $ride->dest_lng, self::DEST_RADIUS_KM, 'tujuan')) {
            return $tooFar;
        }

        // Status selesai & pembayaran (komisi, saldo driver) dicatat bersamaan.
        return DB::transaction(function () use ($request, $ride) {
            $res = $this->advance($request, $ride, Ride::PICKED_UP, Ride::COMPLETED, 'completed_at');
            if ($res->getStatusCode() === 200) {
                RidePayment::settleCompleted($ride->fresh());

                return response()->json(['active' => $ride->fresh(['driver', 'passenger'])->toClientArray()]);
            }

            return $res;
        });
    }

    /**
     * Waktu tempuh wajar sudah lewat sejak penumpang dijemput. Setelah itu perjalanan boleh diselesaikan
     * walau jauh dari titik tujuan (penumpang turun di tempat lain, GPS mati), supaya pesanan tidak macet.
     */
    private function tripTimeElapsed(Ride $ride): bool
    {
        return $ride->picked_up_at !== null
            && now()->gte($ride->picked_up_at->copy()->addMinutes(FareCalculator::estimateMinutes($ride->distance_km)));
    }

    private function ownsRideIn(User $driver, Ride $ride, string $status): bool
    {
        return $ride->driver_id === $driver->id && $ride->status === $status;
    }

    /** Respons penolakan kalau posisi driver belum diketahui atau terlalu jauh; null kalau cukup dekat. */
    private function tooFarFrom(User $driver, float $lat, float $lng, float $maxKm, string $place): ?JsonResponse
    {
        if ($driver->lat === null || $driver->lng === null) {
            return response()->json(['message' => 'Posisimu belum diketahui. Nyalakan GPS dulu.'], 422);
        }

        $km = FareCalculator::haversine($driver->lat, $driver->lng, $lat, $lng);

        return $km > $maxKm
            ? response()->json(['message' => 'Kamu masih '.number_format($km, 1, ',', '.')." km dari {$place}."], 422)
            : null;
    }

    /** Ubah status hanya dari status yang benar & hanya oleh driver pemilik pesanan. */
    private function advance(Request $request, Ride $ride, string $from, string $to, string $timeColumn)
    {
        $updated = Ride::whereKey($ride->id)
            ->where('driver_id', $request->user()->id)
            ->where('status', $from)
            ->update(['status' => $to, $timeColumn => now(), 'updated_at' => now()]);

        if (! $updated) {
            $fresh = $ride->fresh();
            $message = $fresh->status === Ride::CANCELLED
                ? 'Pesanan sudah dibatalkan'.($fresh->cancel_reason ? ': '.$fresh->cancel_reason : '.')
                : 'Status pesanan tidak bisa diubah.';

            return response()->json(['message' => $message], 409);
        }

        return response()->json(['active' => $ride->fresh(['driver', 'passenger'])->toClientArray()]);
    }

    /**
     * Khusus mode simulasi: pesanan "mencari driver" terdekat di mana pun
     * (tanpa batas radius), supaya driver demo bisa langsung pindah ke dekatnya.
     */
    public function simulationTarget(Request $request)
    {
        abort_unless($request->user()->canSimulate(), 404);

        $driver = $request->user();
        $rides = Ride::acceptableBy($driver)->latest()->limit(100)->get();
        if ($rides->isEmpty()) {
            return response()->json(['ride' => null]);
        }

        $ride = $driver->lat !== null && $driver->lng !== null
            ? $rides->sortBy(fn (Ride $r) => FareCalculator::haversine($driver->lat, $driver->lng, $r->pickup_lat, $r->pickup_lng))->first()
            : $rides->first();

        return response()->json(['ride' => [
            'id' => $ride->id,
            'pickup' => ['lat' => $ride->pickup_lat, 'lng' => $ride->pickup_lng, 'address' => $ride->pickup_address],
        ]]);
    }

    private function activeRide(User $driver): ?Ride
    {
        return $driver->ridesAsDriver()
            ->whereIn('status', [Ride::ACCEPTED, Ride::PICKED_UP])
            ->with('driver', 'passenger')
            ->latest('accepted_at')
            ->first();
    }

    /** Pesanan dalam radius yang boleh diterima driver ini: tawaran khusus dulu, lalu dari yang paling dekat. */
    private function nearbyRides(User $driver): array
    {
        $query = Ride::acceptableBy($driver)->with('passenger')->latest();

        if ($driver->lat !== null && $driver->lng !== null) {
            // Saring kasar pakai kotak (bounding box) di database, lalu hitung pasti pakai Haversine.
            $dLat = RideDispatcher::RADIUS_KM / 111;
            $dLng = RideDispatcher::RADIUS_KM / (111 * max(cos(deg2rad($driver->lat)), 0.01));
            $query->whereBetween('pickup_lat', [$driver->lat - $dLat, $driver->lat + $dLat])
                ->whereBetween('pickup_lng', [$driver->lng - $dLng, $driver->lng + $dLng]);
        }

        return $query->limit(50)->get()
            ->map(function (Ride $ride) use ($driver) {
                $item = $ride->toClientArray();
                unset($item['passenger']['phone']); // nomor HP baru dibuka setelah pesanan diterima
                $item['offer_seconds_left'] = $ride->offerSecondsLeft();
                $item['distance_to_pickup_km'] = $driver->lat !== null
                    ? round(FareCalculator::haversine($driver->lat, $driver->lng, $ride->pickup_lat, $ride->pickup_lng), 2)
                    : null;

                return $item;
            })
            ->filter(fn ($r) => $r['distance_to_pickup_km'] === null || $r['distance_to_pickup_km'] <= RideDispatcher::RADIUS_KM)
            ->sortBy(fn ($r) => [$r['offer_seconds_left'] === null, $r['distance_to_pickup_km']])
            ->values()
            ->take(20)
            ->all();
    }
}
