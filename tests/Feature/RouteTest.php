<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RouteTest extends TestCase
{
    use RefreshDatabase;

    private array $coords = [
        'pickup_lat' => -6.1754, 'pickup_lng' => 106.8272,
        'dest_lat' => -6.2088, 'dest_lng' => 106.8456,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.osrm.url' => 'https://osrm.test']);
    }

    /** Jawaban OSRM palsu: 8,2 km, 19 menit, 3 titik. */
    private function fakeOsrm(): void
    {
        Http::fake(['osrm.test/*' => Http::response([
            'code' => 'Ok',
            'routes' => [[
                'distance' => 8200, 'duration' => 1140,
                'geometry' => ['type' => 'LineString', 'coordinates' => [
                    [106.8272, -6.1754], [106.8300, -6.1900], [106.8456, -6.2088],
                ]],
            ]],
        ])]);
    }

    private function passenger(): User
    {
        return User::factory()->create(['role' => 'passenger']);
    }

    public function test_estimasi_memakai_jarak_jalan_dan_mengirim_garis_rute(): void
    {
        $this->fakeOsrm();

        $this->actingAs($this->passenger())->postJson('/penumpang/estimasi', $this->coords)->assertOk()
            ->assertJsonPath('source', 'road')
            ->assertJsonPath('distance_km', 8.2)
            ->assertJsonPath('price', 20500)       // 8,2 × 2.500 = 20.500
            ->assertJsonPath('duration_min', 19)
            ->assertJsonPath('route.0', [-6.1754, 106.8272])   // [lat, lng]
            ->assertJsonCount(3, 'route');
    }

    public function test_harga_pesanan_sama_dengan_estimasi_dan_osrm_dipanggil_sekali(): void
    {
        $this->fakeOsrm();
        $user = $this->passenger();

        $this->actingAs($user)->postJson('/penumpang/estimasi', $this->coords)->assertOk();
        $this->actingAs($user)->postJson('/penumpang/pesan', $this->coords)->assertCreated()
            ->assertJsonPath('ride.distance_km', 8.2)
            ->assertJsonPath('ride.price', 20500);

        Http::assertSentCount(1); // kedua kalinya diambil dari cache
    }

    public function test_osrm_gagal_kembali_ke_perkiraan_garis_lurus(): void
    {
        Http::fake(['osrm.test/*' => Http::response('error', 500)]);

        $this->actingAs($this->passenger())->postJson('/penumpang/estimasi', $this->coords)->assertOk()
            ->assertJsonPath('source', 'estimate')
            ->assertJsonPath('route', null)
            ->assertJsonPath('price', 14000);
    }

    public function test_endpoint_rute_untuk_penumpang_dan_driver_yang_login(): void
    {
        $this->fakeOsrm();
        $q = 'from_lat=-6.1754&from_lng=106.8272&to_lat=-6.2088&to_lng=106.8456';

        $this->getJson('/rute?'.$q)->assertUnauthorized();

        $driver = User::factory()->create(['role' => 'driver', 'vehicle_plate' => 'B 1 AB']);
        $this->actingAs($driver)->getJson('/rute?'.$q)->assertOk()
            ->assertJsonPath('route.distance_km', 8.2)
            ->assertJsonCount(3, 'route.coords');

        $this->actingAs($driver)->getJson('/rute?from_lat=999')->assertJsonValidationErrors(['from_lat', 'to_lat']);
    }
}
