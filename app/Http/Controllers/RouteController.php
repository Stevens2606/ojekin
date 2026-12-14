<?php

namespace App\Http\Controllers;

use App\Services\FareCalculator;
use App\Services\RouteService;
use Illuminate\Http\Request;

/** Garis rute jalan untuk digambar di peta (penumpang & driver). */
class RouteController extends Controller
{
    public function show(Request $request, RouteService $routes)
    {
        $c = array_map('floatval', $request->validate([
            'from_lat' => ['required', 'numeric', 'between:-90,90'],
            'from_lng' => ['required', 'numeric', 'between:-180,180'],
            'to_lat' => ['required', 'numeric', 'between:-90,90'],
            'to_lng' => ['required', 'numeric', 'between:-180,180'],
        ]));

        // Hanya untuk jarak yang masuk akal untuk ojek.
        if (FareCalculator::haversine($c['from_lat'], $c['from_lng'], $c['to_lat'], $c['to_lng']) > 100) {
            return response()->json(['route' => null]);
        }

        $route = $routes->route($c['from_lat'], $c['from_lng'], $c['to_lat'], $c['to_lng']);

        return response()->json(['route' => $route]);
    }
}
