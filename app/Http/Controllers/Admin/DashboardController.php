<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $today = Carbon::today();
        $completed = Ride::where('status', Ride::COMPLETED);

        $stats = [
            'passengers' => User::where('role', User::ROLE_PASSENGER)->count(),
            'drivers' => User::where('role', User::ROLE_DRIVER)->where('status', User::STATUS_ACTIVE)->count(),
            'drivers_online' => User::availableDrivers()->count(),
            'drivers_pending' => User::where('role', User::ROLE_DRIVER)->where('status', User::STATUS_PENDING)->count(),
            'rides_today' => Ride::where('created_at', '>=', $today)->count(),
            'rides_active' => Ride::active()->count(),
            'completed_today' => (clone $completed)->where('completed_at', '>=', $today)->count(),
            'revenue_today' => (int) (clone $completed)->where('completed_at', '>=', $today)->sum('price'),
            'commission_today' => (int) (clone $completed)->where('completed_at', '>=', $today)->sum('commission'),
            'commission_month' => (int) (clone $completed)->where('completed_at', '>=', $today->copy()->startOfMonth())->sum('commission'),
            'revenue_month' => (int) (clone $completed)->where('completed_at', '>=', $today->copy()->startOfMonth())->sum('price'),
            'cancelled_today' => Ride::where('status', Ride::CANCELLED)
                ->where(fn ($q) => $q->where('cancelled_at', '>=', $today)
                    ->orWhere(fn ($w) => $w->whereNull('cancelled_at')->where('updated_at', '>=', $today)))
                ->count(),
        ];

        return view('admin.dashboard', [
            'stats' => $stats,
            'chart' => $this->dailyChart(14),
            'live' => $this->liveData(),
            'pendingDrivers' => User::where('role', User::ROLE_DRIVER)->where('status', User::STATUS_PENDING)
                ->oldest()->limit(5)->get(),
            'recentRides' => Ride::with('passenger', 'driver')->latest()->limit(8)->get(),
        ]);
    }

    /** Data peta langsung (dipanggil ulang tiap 10 detik). */
    public function live()
    {
        return response()->json($this->liveData());
    }

    /** Jumlah pesanan selesai & pendapatan per hari. */
    private function dailyChart(int $days): array
    {
        $from = Carbon::today()->subDays($days - 1);

        $rows = Ride::where('status', Ride::COMPLETED)
            ->where('completed_at', '>=', $from)
            ->selectRaw('DATE(completed_at) as day, COUNT(*) as trips, SUM(price) as revenue')
            ->groupBy(DB::raw('DATE(completed_at)'))
            ->get()
            ->keyBy('day');

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->copy()->addDays($i);
            $row = $rows->get($d->toDateString());
            $out[] = [
                'date' => $d->toDateString(),
                'label' => $d->translatedFormat('d M'),
                'day' => $d->translatedFormat('D'),
                'trips' => (int) ($row->trips ?? 0),
                'revenue' => (int) ($row->revenue ?? 0),
            ];
        }

        return $out;
    }

    private function liveData(): array
    {
        $busy = Ride::whereIn('status', [Ride::ACCEPTED, Ride::PICKED_UP])->pluck('driver_id')->flip();

        // Driver yang sedang mengantar tetap ditampilkan walau posisinya lama, supaya admin bisa menanganinya.
        $drivers = User::where(fn ($q) => $q->availableDrivers()->orWhereIn('id', $busy->keys()))
            ->whereNotNull('lat')
            ->get(['id', 'name', 'vehicle_plate', 'lat', 'lng', 'location_updated_at']);

        return [
            'drivers' => $drivers->map(fn (User $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'plate' => $d->vehicle_plate,
                'lat' => $d->lat,
                'lng' => $d->lng,
                'busy' => $busy->has($d->id),
                'seen' => $d->location_updated_at?->diffForHumans(),
            ])->values(),
            'rides' => Ride::active()->with('passenger:id,name')->latest()->limit(100)->get()
                ->map(fn (Ride $r) => [
                    'id' => $r->id,
                    'status' => $r->status,
                    'status_label' => $r->statusLabel(),
                    'passenger' => $r->passenger?->name,
                    'pickup' => ['lat' => $r->pickup_lat, 'lng' => $r->pickup_lng, 'address' => $r->pickup_address],
                    'dest' => ['lat' => $r->dest_lat, 'lng' => $r->dest_lng, 'address' => $r->dest_address],
                    'url' => route('admin.rides.show', $r),
                ])->values(),
        ];
    }
}
