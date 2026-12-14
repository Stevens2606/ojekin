<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Rute jalan sebenarnya dari OSRM (data OpenStreetMap).
 *
 * Kalau OSRM mati / lambat / dimatikan lewat config, method route() mengembalikan
 * null dan aplikasi kembali memakai perkiraan garis lurus × 1,3.
 */
class RouteService
{
    /** Batas titik garis rute yang dikirim ke browser (supaya respons tetap kecil). */
    private const MAX_POINTS = 400;

    /**
     * @return array{distance_km: float, duration_min: int, coords: list<array{0: float, 1: float}>}|null
     */
    public function route(float $lat1, float $lng1, float $lat2, float $lng2): ?array
    {
        $base = rtrim((string) config('services.osrm.url'), '/');
        if ($base === '') {
            return null;
        }

        // Koordinat dibulatkan ±1 m supaya cache sering kena.
        $key = 'route:'.implode(',', array_map(fn ($v) => number_format($v, 5, '.', ''), [$lat1, $lng1, $lat2, $lng2]));

        $cached = Cache::get($key);
        if ($cached !== null) {
            return $cached ?: null; // false = pernah gagal, jangan coba lagi sebentar
        }

        $result = $this->fetch($base, $lat1, $lng1, $lat2, $lng2);

        // Sukses disimpan sehari; gagal disimpan 1 menit supaya tidak membanjiri OSRM.
        Cache::put($key, $result ?? false, $result ? now()->addDay() : now()->addMinute());

        return $result;
    }

    private function fetch(string $base, float $lat1, float $lng1, float $lat2, float $lng2): ?array
    {
        $url = sprintf('%s/route/v1/%s/%F,%F;%F,%F', $base, config('services.osrm.profile', 'driving'), $lng1, $lat1, $lng2, $lat2);

        try {
            $res = Http::timeout((int) config('services.osrm.timeout', 5))
                ->acceptJson()
                ->get($url, ['overview' => 'full', 'geometries' => 'geojson', 'alternatives' => 'false', 'steps' => 'false']);

            $route = $res->json('routes.0');
            if (! $res->ok() || $res->json('code') !== 'Ok' || ! $route) {
                return null;
            }

            $coords = array_map(
                fn ($p) => [round((float) $p[1], 6), round((float) $p[0], 6)], // GeoJSON [lng, lat] -> [lat, lng]
                $route['geometry']['coordinates'] ?? []
            );
            if (count($coords) < 2) {
                return null;
            }

            return [
                'distance_km' => round(((float) $route['distance']) / 1000, 2),
                'duration_min' => max(1, (int) round(((float) $route['duration']) / 60)),
                'coords' => $this->thin($coords),
            ];
        } catch (Throwable $e) {
            Log::warning('OSRM gagal: '.$e->getMessage());

            return null;
        }
    }

    /** Kurangi jumlah titik secara merata, titik awal & akhir tetap. */
    private function thin(array $coords): array
    {
        $n = count($coords);
        if ($n <= self::MAX_POINTS) {
            return $coords;
        }

        $step = ($n - 1) / (self::MAX_POINTS - 1);
        $out = [];
        for ($i = 0; $i < self::MAX_POINTS; $i++) {
            $out[] = $coords[(int) round($i * $step)];
        }

        return $out;
    }
}
