<?php

namespace Tests\Feature;

use App\Models\Ride;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimulationTest extends TestCase
{
    use RefreshDatabase;

    private function ride(float $lat, float $lng, string $status = Ride::SEARCHING): Ride
    {
        return Ride::create([
            'passenger_id' => User::factory()->create(['role' => 'passenger'])->id,
            'pickup_lat' => $lat, 'pickup_lng' => $lng, 'dest_lat' => $lat + 0.02, 'dest_lng' => $lng,
            'distance_km' => 3, 'price' => 10000, 'status' => $status,
        ]);
    }

    public function test_driver_jauh_tetap_dapat_pesanan_terdekat_untuk_simulasi(): void
    {
        // Driver di California, pesanan di Toba & Jakarta
        $driver = User::factory()->create(['role' => 'driver', 'vehicle_plate' => 'B 1', 'lat' => 37.42, 'lng' => -122.08]);
        $toba = $this->ride(2.384, 99.148);
        $this->ride(-6.17, 106.82, Ride::ACCEPTED); // sudah diambil, diabaikan

        $this->actingAs($driver)->getJson('/driver/simulasi/pesanan-terdekat')->assertOk()
            ->assertJsonPath('ride.id', $toba->id)
            ->assertJsonPath('ride.pickup.lat', 2.384);
    }

    public function test_memilih_pesanan_yang_paling_dekat(): void
    {
        $driver = User::factory()->create(['role' => 'driver', 'vehicle_plate' => 'B 1', 'lat' => -6.18, 'lng' => 106.83]);
        $this->ride(2.384, 99.148);              // Toba, jauh
        $jakarta = $this->ride(-6.17, 106.82);   // Jakarta, dekat

        $this->actingAs($driver)->getJson('/driver/simulasi/pesanan-terdekat')
            ->assertJsonPath('ride.id', $jakarta->id);
    }

    public function test_bisa_dimatikan_dan_hanya_untuk_driver(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'passenger']))
            ->getJson('/driver/simulasi/pesanan-terdekat')->assertForbidden();

        config(['ojekin.simulation' => false]);
        $this->actingAs(User::factory()->create(['role' => 'driver', 'vehicle_plate' => 'B 1']))
            ->getJson('/driver/simulasi/pesanan-terdekat')->assertNotFound();
    }
}
