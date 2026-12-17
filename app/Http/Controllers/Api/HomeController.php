<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use App\Services\FareCalculator;
use App\Services\HomeSummary;
use Illuminate\Http\Request;

/** Data Beranda untuk aplikasi mobile (sama dengan Beranda web). */
class HomeController extends Controller
{
    public function passenger(Request $request)
    {
        $d = HomeSummary::passenger($request->user());

        return response()->json([
            'active_ride' => $d['activeRide']?->toClientArray(),
            'to_rate' => $d['toRate']?->toClientArray(),
            'recent_destinations' => $d['recentDest']->map(fn (Ride $r) => [
                'lat' => $r->dest_lat,
                'lng' => $r->dest_lng,
                'address' => $r->dest_address,
            ])->values(),
            'month' => $d['month'],
            'balance' => $d['balance'],
            'fare' => [
                'min_price' => FareCalculator::MIN_PRICE,
                'price_per_km' => FareCalculator::PRICE_PER_KM,
            ],
        ]);
    }

    public function driver(Request $request)
    {
        $driver = $request->user();
        $d = HomeSummary::driver($driver);

        return response()->json([
            'user' => AuthController::userArray($driver),
            'rating' => $d['rating'],
            'active_ride' => $d['activeRide']?->toClientArray(),
            'today' => $d['today'],
            'week' => $d['week'],
            'balance' => $d['balance'],
            'recent' => $d['recent']->map(fn (Ride $r) => [
                'id' => $r->id,
                'passenger' => $r->passenger?->name,
                'dest_address' => $r->dest_address,
                'price' => $r->price,
                'rating' => $r->rating,
                'completed_label' => $r->completed_at?->diffForHumans(),
            ])->values(),
        ]);
    }
}
