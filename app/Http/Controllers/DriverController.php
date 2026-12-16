<?php

namespace App\Http\Controllers;

use App\Models\Ride;
use App\Models\User;
use App\Services\FareCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DriverController extends Controller
{
    /** Radius pencarian pesanan untuk driver (km, garis lurus). */
    private const NEARBY_RADIUS_KM = 10;

    /** Beranda driver: status, pendapatan, pesanan masuk. */
    public function home(Request $request)
    {
        $driver = $request->user();
        $done = $driver->ridesAsDriver()->where('status', Ride::COMPLETED);
        $today = now()->startOfDay();
        $week = now()->startOfWeek();

        return view('driver.home', [
            'driver' => $driver,
            'rating' => $driver->ratingSummary(),
            'activeRide' => $this->activeRide($driver),
            'today' => [
                'trips' => (clone $done)->where('completed_at', '>=', $today)->count(),
                'earnings' => (int) (clone $done)->where('completed_at', '>=', $today)->sum('price'),
                'km' => round((float) (clone $done)->where('completed_at', '>=', $today)->sum('distance_km'), 1),
            ],
            'week' => [
                'trips' => (clone $done)->where('completed_at', '>=', $week)->count(),
                'earnings' => (int) (clone $done)->where('completed_at', '>=', $week)->sum('price'),
            ],
            'recent' => (clone $done)->with('passenger')->latest('completed_at')->limit(3)->get(),
        ]);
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
        $driver = $request->user();
        $active = $this->activeRide($driver);

        if ($active) {
            return response()->json(['active' => $active->toClientArray(), 'nearby' => []]);
        }

        return response()->json([
            'active' => null,
            'nearby' => $driver->is_online ? $this->nearbyRides($driver) : [],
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

        $won = DB::transaction(function () use ($ride, $driver) {
            return Ride::whereKey($ride->id)
                ->where('status', Ride::SEARCHING)
                ->whereNull('driver_id')
                ->update([
                    'driver_id' => $driver->id,
                    'status' => Ride::ACCEPTED,
                    'accepted_at' => now(),
                    'updated_at' => now(),
                ]) === 1;
        });

        if (! $won) {
            return response()->json(['message' => 'Yah, pesanan ini sudah diambil driver lain atau dibatalkan.'], 409);
        }

        return response()->json(['active' => $ride->fresh(['driver', 'passenger'])->toClientArray()]);
    }

    /** Penumpang sudah dijemput. */
    public function pickup(Request $request, Ride $ride)
    {
        return $this->advance($request, $ride, Ride::ACCEPTED, Ride::PICKED_UP, 'picked_up_at');
    }

    /** Perjalanan selesai. */
    public function complete(Request $request, Ride $ride)
    {
        return $this->advance($request, $ride, Ride::PICKED_UP, Ride::COMPLETED, 'completed_at');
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
                ? 'Pesanan sudah dibatalkan penumpang.'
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
        abort_unless(config('ojekin.simulation'), 404);

        $driver = $request->user();
        $rides = Ride::where('status', Ride::SEARCHING)->latest()->limit(100)->get();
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

    /** Pesanan 'searching' dalam radius, diurutkan dari yang paling dekat. */
    private function nearbyRides(User $driver): array
    {
        $query = Ride::where('status', Ride::SEARCHING)->with('passenger')->latest();

        if ($driver->lat !== null && $driver->lng !== null) {
            // Saring kasar pakai kotak (bounding box) di database, lalu hitung pasti pakai Haversine.
            $dLat = self::NEARBY_RADIUS_KM / 111;
            $dLng = self::NEARBY_RADIUS_KM / (111 * max(cos(deg2rad($driver->lat)), 0.01));
            $query->whereBetween('pickup_lat', [$driver->lat - $dLat, $driver->lat + $dLat])
                ->whereBetween('pickup_lng', [$driver->lng - $dLng, $driver->lng + $dLng]);
        }

        return $query->limit(50)->get()
            ->map(function (Ride $ride) use ($driver) {
                $item = $ride->toClientArray();
                $item['distance_to_pickup_km'] = $driver->lat !== null
                    ? round(FareCalculator::haversine($driver->lat, $driver->lng, $ride->pickup_lat, $ride->pickup_lng), 2)
                    : null;

                return $item;
            })
            ->filter(fn ($r) => $r['distance_to_pickup_km'] === null || $r['distance_to_pickup_km'] <= self::NEARBY_RADIUS_KM)
            ->sortBy('distance_to_pickup_km')
            ->values()
            ->take(20)
            ->all();
    }
}
