<?php

namespace App\Services;

/**
 * Menghitung jarak & harga perjalanan. Selalu dihitung di server
 * supaya harga tidak bisa diubah dari browser.
 */
class FareCalculator
{
    public const ROAD_FACTOR = 1.3;     // garis lurus -> perkiraan jarak jalan
    public const PRICE_PER_KM = 2500;   // Rp per km
    public const MIN_PRICE = 10000;     // harga minimal
    public const ROUND_TO = 500;        // dibulatkan ke Rp 500

    /** Jarak garis lurus (km) dengan rumus Haversine. */
    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Perkiraan jarak tempuh (km), 2 angka di belakang koma. */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        return round(self::haversine($lat1, $lng1, $lat2, $lng2) * self::ROAD_FACTOR, 2);
    }

    /** Harga dalam rupiah dari jarak (km). */
    public static function price(float $distanceKm): int
    {
        $raw = max(self::MIN_PRICE, $distanceKm * self::PRICE_PER_KM);

        return (int) (round($raw / self::ROUND_TO) * self::ROUND_TO);
    }

    /**
     * Estimasi dari rute jalan sebenarnya (OSRM). Kalau rute tidak tersedia,
     * kembali ke perkiraan garis lurus × 1,3.
     *
     * @return array{distance_km: float, price: int, duration_min: int, route: list<array{0: float, 1: float}>|null, source: string}
     */
    public static function quoteByRoad(float $lat1, float $lng1, float $lat2, float $lng2): array
    {
        $route = app(RouteService::class)->route($lat1, $lng1, $lat2, $lng2);

        if ($route) {
            $distance = max(0.01, $route['distance_km']);

            return [
                'distance_km' => $distance,
                'price' => self::price($distance),
                'duration_min' => $route['duration_min'],
                'route' => $route['coords'],
                'source' => 'road',
            ];
        }

        $quote = self::quote($lat1, $lng1, $lat2, $lng2);

        return $quote + [
            'duration_min' => self::estimateMinutes($quote['distance_km']),
            'route' => null,
            'source' => 'estimate',
        ];
    }

    /** Perkiraan waktu tempuh motor di kota (±25 km/jam). */
    public static function estimateMinutes(float $distanceKm): int
    {
        return max(1, (int) round($distanceKm / 25 * 60));
    }

    /** @return array{distance_km: float, price: int} */
    public static function quote(float $lat1, float $lng1, float $lat2, float $lng2): array
    {
        $distance = self::distanceKm($lat1, $lng1, $lat2, $lng2);

        return ['distance_km' => $distance, 'price' => self::price($distance)];
    }
}
