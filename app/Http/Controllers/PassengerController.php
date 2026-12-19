<?php

namespace App\Http\Controllers;

use App\Models\Ride;
use App\Services\CancellationPolicy;
use App\Services\ExpiredRides;
use App\Services\FareCalculator;
use App\Services\HomeSummary;
use App\Services\Payment\RidePayment;
use App\Services\Payment\Wallet;
use App\Services\RideDispatcher;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PassengerController extends Controller
{
    /** Batas jarak supaya pesanan masuk akal untuk ojek. */
    private const MAX_DISTANCE_KM = 100;

    /** Beranda penumpang (halaman pertama setelah login). */
    public function home(Request $request)
    {
        return view('passenger.home', HomeSummary::passenger($request->user()));
    }

    /** Peta pemesanan. Bisa diisi tujuan otomatis: ?tujuan_lat=&tujuan_lng=&tujuan= */
    public function book(Request $request)
    {
        ExpiredRides::cancel($request->user());
        $ride = $request->user()->ridesAsPassenger()->active()->with('driver')->latest()->first();

        $prefill = null;
        if (! $ride && is_numeric($request->query('tujuan_lat')) && is_numeric($request->query('tujuan_lng'))) {
            $lat = (float) $request->query('tujuan_lat');
            $lng = (float) $request->query('tujuan_lng');
            if (abs($lat) <= 90 && abs($lng) <= 180) {
                $prefill = ['lat' => $lat, 'lng' => $lng, 'address' => mb_substr((string) $request->query('tujuan', ''), 0, 255) ?: null];
            }
        }

        return view('passenger.dashboard', [
            'activeRide' => $ride?->toClientArray(),
            'prefillDest' => $prefill,
            'focusDest' => $request->query('fokus') === 'tujuan',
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

        // Biaya pembatalan sebelumnya (kalau ada) ikut ditagih di pesanan berikutnya.
        $due = (int) $request->user()->newQuery()->whereKey($request->user()->id)->value('cancel_fee_due');
        $balance = Wallet::balance($request->user()->id);

        return response()->json($quote + [
            'pending_fee' => $due,
            'balance' => $balance,
            'balance_label' => Money::rupiah($balance),
            'wallet_enough' => $balance >= $quote['price'] + $due,
            'total' => $quote['price'] + $due,
            'price_label' => 'Rp '.number_format($quote['price'] + $due, 0, ',', '.'),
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
        $method = $request->validate([
            'payment_method' => ['nullable', 'in:'.RidePayment::CASH.','.RidePayment::WALLET],
        ])['payment_method'] ?? RidePayment::CASH;

        // Rute yang sama dengan estimasi (diambil dari cache), jadi harga = yang dilihat penumpang.
        $road = FareCalculator::quoteByRoad($c['pickup_lat'], $c['pickup_lng'], $c['dest_lat'], $c['dest_lng']);
        $quote = ['distance_km' => $road['distance_km'], 'price' => $road['price']];
        if ($quote['distance_km'] > self::MAX_DISTANCE_KM || $quote['distance_km'] < 0.1) {
            return response()->json(['message' => 'Jarak perjalanan tidak valid.'], 422);
        }

        $user = $request->user();
        ExpiredRides::cancel($user);

        $ride = DB::transaction(function () use ($user, $c, $extra, $quote, $method) {
            // Satu penumpang hanya boleh punya satu pesanan aktif.
            if ($user->ridesAsPassenger()->active()->lockForUpdate()->exists()) {
                return null;
            }

            // Biaya pembatalan sebelumnya ikut ditagih di pesanan ini.
            $due = (int) $user->newQuery()->whereKey($user->id)->lockForUpdate()->value('cancel_fee_due');

            // OjekinPay: saldo harus cukup untuk seluruh harga (dipotong sekarang, dikembalikan kalau batal).
            if ($method === RidePayment::WALLET && Wallet::balance($user->id) < $quote['price'] + $due) {
                return 'saldo';
            }
            if ($due > 0) {
                $user->newQuery()->whereKey($user->id)->update(['cancel_fee_due' => 0]);
            }

            $ride = Ride::create($c + $extra + [
                'distance_km' => $quote['distance_km'],
                'price' => $quote['price'] + $due,
                'extra_fee' => $due,
                'payment_method' => $method,
                'passenger_id' => $user->id,
                'status' => Ride::SEARCHING,
                'open_to_all' => false, // ditawarkan bergiliran dulu
            ]);
            RidePayment::hold($ride);

            return $ride;
        });

        if ($ride === 'saldo') {
            return response()->json(['message' => 'Saldo OjekinPay tidak cukup. Isi saldo dulu atau pilih Tunai.'], 422);
        }
        if (! $ride) {
            return response()->json(['message' => 'Kamu masih punya pesanan yang berjalan.'], 409);
        }

        RideDispatcher::advanceAll();

        return response()->json(['ride' => $ride->load('driver', 'passenger')->toClientArray()], 201);
    }

    /** Dipanggil tiap 3 detik oleh browser (polling). */
    public function current(Request $request)
    {
        $user = $request->user();
        ExpiredRides::cancel($user);
        RideDispatcher::advanceAll();
        $ride = $user->ridesAsPassenger()->active()->with('driver', 'passenger')->latest()->first();

        // Kalau tidak ada yang aktif, kirim pesanan terakhir yang baru saja selesai/batal
        // supaya penumpang melihat perubahan status terakhirnya.
        if (! $ride && $request->filled('last_id')) {
            $ride = $user->ridesAsPassenger()->with('driver', 'passenger')->find($request->integer('last_id'));
        }

        return response()->json(['ride' => $ride?->toClientArray()]);
    }

    /** Batalkan pesanan: hanya boleh sebelum penumpang dijemput. */
    /**
     * Batalkan pesanan. Alasan wajib. Gratis/berbayar mengikuti CancellationPolicy;
     * biaya dicatat dan ditambahkan ke pesanan berikutnya.
     */
    public function cancel(Request $request, Ride $ride)
    {
        $user = $request->user();
        abort_unless($ride->passenger_id === $user->id, 404);

        $data = $request->validate([
            'reason' => ['required', 'string', 'in:'.implode(',', array_keys(CancellationPolicy::PASSENGER_REASONS))],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['reason.required' => 'Pilih alasan pembatalan.', 'reason.in' => 'Pilih alasan pembatalan.']);

        $result = DB::transaction(function () use ($ride, $user, $data) {
            $locked = Ride::whereKey($ride->id)->lockForUpdate()->first();
            $policy = CancellationPolicy::forPassenger($locked);
            if (! $policy['allowed']) {
                return null;
            }

            $reason = CancellationPolicy::PASSENGER_REASONS[$data['reason']];
            if (! empty($data['note'])) {
                $reason .= ': '.trim($data['note']);
            }

            $locked->update([
                'status' => Ride::CANCELLED,
                'cancelled_by' => 'passenger',
                'cancel_reason' => mb_substr($reason, 0, 255),
                'cancel_fee' => $policy['fee'],
                'cancelled_at' => now(),
            ]);
            RidePayment::settleCancelled($locked, $policy['fee']);

            return $policy;
        });

        if (! $result) {
            return response()->json(['message' => 'Pesanan tidak bisa dibatalkan lagi.'], 409);
        }

        return response()->json([
            'ride' => $ride->fresh(['driver', 'passenger'])->toClientArray(),
            'fee' => $result['fee'],
        ]);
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
