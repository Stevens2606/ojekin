<?php

namespace App\Http\Controllers;

use App\Models\Ride;
use App\Services\FareCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PassengerController extends Controller
{
    /** Batas jarak supaya pesanan masuk akal untuk ojek. */
    private const MAX_DISTANCE_KM = 100;

    public function dashboard(Request $request)
    {
        $ride = $request->user()->ridesAsPassenger()->active()->with('driver')->latest()->first();

        return view('passenger.dashboard', [
            'activeRide' => $ride?->toClientArray(),
        ]);
    }

    /** Estimasi jarak & harga (dihitung di server). */
    public function quote(Request $request)
    {
        $c = $this->validateCoords($request);
        $quote = FareCalculator::quote($c['pickup_lat'], $c['pickup_lng'], $c['dest_lat'], $c['dest_lng']);

        if ($quote['distance_km'] > self::MAX_DISTANCE_KM) {
            return response()->json(['message' => 'Jarak terlalu jauh (maks. '.self::MAX_DISTANCE_KM.' km).'], 422);
        }
        if ($quote['distance_km'] < 0.1) {
            return response()->json(['message' => 'Titik jemput dan tujuan terlalu dekat.'], 422);
        }

        return response()->json($quote + [
            'price_label' => 'Rp '.number_format($quote['price'], 0, ',', '.'),
        ]);
    }

    /** Buat pesanan baru. */
    public function store(Request $request)
    {
        $c = $this->validateCoords($request);
        $extra = $request->validate([
            'pickup_address' => ['nullable', 'string', 'max:255'],
            'dest_address' => ['nullable', 'string', 'max:255'],
        ]);

        $quote = FareCalculator::quote($c['pickup_lat'], $c['pickup_lng'], $c['dest_lat'], $c['dest_lng']);
        if ($quote['distance_km'] > self::MAX_DISTANCE_KM || $quote['distance_km'] < 0.1) {
            return response()->json(['message' => 'Jarak perjalanan tidak valid.'], 422);
        }

        $user = $request->user();

        $ride = DB::transaction(function () use ($user, $c, $extra, $quote) {
            // Satu penumpang hanya boleh punya satu pesanan aktif.
            if ($user->ridesAsPassenger()->active()->lockForUpdate()->exists()) {
                return null;
            }

            return Ride::create($c + $extra + $quote + [
                'passenger_id' => $user->id,
                'status' => Ride::SEARCHING,
            ]);
        });

        if (! $ride) {
            return response()->json(['message' => 'Kamu masih punya pesanan yang berjalan.'], 409);
        }

        return response()->json(['ride' => $ride->load('driver', 'passenger')->toClientArray()], 201);
    }

    /** Dipanggil tiap 3 detik oleh browser (polling). */
    public function current(Request $request)
    {
        $user = $request->user();
        $ride = $user->ridesAsPassenger()->active()->with('driver', 'passenger')->latest()->first();

        // Kalau tidak ada yang aktif, kirim pesanan terakhir yang baru saja selesai/batal
        // supaya penumpang melihat perubahan status terakhirnya.
        if (! $ride && $request->filled('last_id')) {
            $ride = $user->ridesAsPassenger()->with('driver', 'passenger')->find($request->integer('last_id'));
        }

        return response()->json(['ride' => $ride?->toClientArray()]);
    }

    /** Batalkan pesanan: hanya boleh sebelum penumpang dijemput. */
    public function cancel(Request $request, Ride $ride)
    {
        abort_unless($ride->passenger_id === $request->user()->id, 404);

        $updated = Ride::whereKey($ride->id)
            ->whereIn('status', [Ride::SEARCHING, Ride::ACCEPTED])
            ->update(['status' => Ride::CANCELLED, 'updated_at' => now()]);

        if (! $updated) {
            return response()->json(['message' => 'Pesanan tidak bisa dibatalkan lagi.'], 409);
        }

        return response()->json(['ride' => $ride->fresh(['driver', 'passenger'])->toClientArray()]);
    }

    /** @return array{pickup_lat: float, pickup_lng: float, dest_lat: float, dest_lng: float} */
    private function validateCoords(Request $request): array
    {
        $data = $request->validate([
            'pickup_lat' => ['required', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['required', 'numeric', 'between:-180,180'],
            'dest_lat' => ['required', 'numeric', 'between:-90,90'],
            'dest_lng' => ['required', 'numeric', 'between:-180,180'],
        ], [], [
            'pickup_lat' => 'titik jemput', 'pickup_lng' => 'titik jemput',
            'dest_lat' => 'tujuan', 'dest_lng' => 'tujuan',
        ]);

        return array_map('floatval', $data);
    }
}
