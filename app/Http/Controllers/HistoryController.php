<?php

namespace App\Http\Controllers;

use App\Models\Ride;
use Illuminate\Http\Request;

class HistoryController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $relation = $user->isDriver() ? $user->ridesAsDriver() : $user->ridesAsPassenger();

        $completed = (clone $relation)->where('status', Ride::COMPLETED);

        return view('history.index', [
            'isDriver' => $user->isDriver(),
            'totalTrips' => (clone $completed)->count(),
            'totalMoney' => (int) (clone $completed)->sum($user->isDriver() ? \Illuminate\Support\Facades\DB::raw('CASE WHEN driver_earning > 0 THEN driver_earning ELSE price END') : 'price'),
            'totalKm' => (float) (clone $completed)->sum('distance_km'),
            'rating' => $user->isDriver() ? $user->ratingSummary() : null,
            'rides' => $relation->with($user->isDriver() ? 'passenger' : 'driver')
                ->latest()
                ->paginate(10),
        ]);
    }
}
