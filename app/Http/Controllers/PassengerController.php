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
        $quote = FareCalculator::quoteByRoad($c['pickup_lat'], $c['pickup_lng'], $c['dest_lat'], $c['dest_lng']);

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

        // Rute yang sama dengan estimasi (diambil dari cache), jadi harga = yang dilihat penumpang.
        $road = FareCalculator::quoteByRoad($c['pickup_lat'], $c['pickup_lng'], $c['dest_lat'], $c['dest_lng']);
        $quote = ['distance_km' => $road['distance_km'], 'price' => $road['price']];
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

    /**
     * Beri rating (1-5 bintang) + ulasan opsional untuk driver.
     * Hanya untuk perjalanan sendiri yang sudah selesai, dan hanya sekali:
     * UPDATE ... WHERE rating IS NULL memastikan dua kiriman bersamaan
     * tidak saling menimpa.
     */
    public function rate(Request $request, Ride $ride)
    {
        abort_unless($ride->passenger_id === $request->user()->id, 404);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'review' => ['nullable', 'string', 'max:'.Ride::REVIEW_MAX],
        ], [
            'rating.required' => 'Pilih jumlah bintang dulu.',
            'rating.between' => 'Rating harus 1 sampai 5 bintang.',
        ], ['review' => 'ulasan']);

        $review = isset($data['review']) ? trim($data['review']) : null;

        $updated = Ride::whereKey($ride->id)
            ->where('status', Ride::COMPLETED)
            ->whereNotNull('driver_id')
            ->whereNull('rating')
            ->update([
                'rating' => (int) $data['rating'],
                'review' => $review !== '' ? $review : null,
                'rated_at' => now(),
                'updated_at' => now(),
            ]);

        if (! $updated) {
            $message = $ride->status === Ride::COMPLETED
                ? 'Perjalanan ini sudah kamu nilai.'
                : 'Hanya perjalanan yang sudah selesai yang bisa dinilai.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->with('error', $message);
        }

        if (! $request->expectsJson()) {
            return back()->with('success', 'Terima kasih! Rating kamu sudah terkirim.');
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
