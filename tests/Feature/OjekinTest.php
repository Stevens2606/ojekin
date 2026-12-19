<?php

namespace Tests\Feature;

use App\Models\Ride;
use App\Models\User;
use App\Services\FareCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OjekinTest extends TestCase
{
    use RefreshDatabase;

    private function passenger(): User
    {
        return User::factory()->create(['role' => 'passenger']);
    }

    private function driver(array $attrs = []): User
    {
        return User::factory()->create($attrs + [
            'role' => 'driver', 'vehicle_plate' => 'B 1 AB', 'is_online' => true,
            'lat' => -6.1754, 'lng' => 106.8272,
        ]);
    }

    private function rideFor(User $passenger): Ride
    {
        return Ride::create([
            'passenger_id' => $passenger->id,
            'pickup_lat' => -6.1760, 'pickup_lng' => 106.8280,
            'dest_lat' => -6.2088, 'dest_lng' => 106.8456,
            'distance_km' => 5.5, 'price' => 14000, 'status' => Ride::SEARCHING,
        ]);
    }

    public function test_tarif_minimal_dan_pembulatan(): void
    {
        $this->assertSame(10000, FareCalculator::price(1));       // minimal
        $this->assertSame(14000, FareCalculator::price(5.5));     // 13.750 -> 14.000
        $this->assertSame(12500, FareCalculator::price(5.05));    // 12.625 -> 12.500
    }

    public function test_penumpang_tidak_bisa_buka_halaman_driver_dan_sebaliknya(): void
    {
        $this->actingAs($this->passenger())->get('/driver')->assertRedirect(route('passenger.dashboard'));
        $this->actingAs($this->driver())->get('/penumpang')->assertRedirect(route('driver.dashboard'));
        $this->actingAs($this->driver())->postJson('/penumpang/pesan', [])->assertForbidden();
    }

    public function test_daftar_sebagai_driver_wajib_plat(): void
    {
        $this->post('/daftar', [
            'name' => 'Driver Baru', 'email' => 'baru@test.id', 'phone' => '0812',
            'role' => 'driver', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('vehicle_plate');
    }

    public function test_harga_dihitung_di_server(): void
    {
        $res = $this->actingAs($this->passenger())->postJson('/penumpang/pesan', [
            'pickup_lat' => -6.1754, 'pickup_lng' => 106.8272,
            'dest_lat' => -6.2088, 'dest_lng' => 106.8456,
            'price' => 1, // diabaikan server
        ])->assertCreated();

        $this->assertSame(14000, $res->json('ride.price'));
        $this->assertSame('searching', $res->json('ride.status'));
    }

    public function test_hanya_satu_driver_yang_bisa_menerima_pesanan(): void
    {
        $ride = $this->rideFor($this->passenger());
        $a = $this->driver();
        $b = $this->driver();

        $this->actingAs($a)->postJson("/driver/pesanan/{$ride->id}/terima")->assertOk();
        $this->actingAs($b)->postJson("/driver/pesanan/{$ride->id}/terima")->assertStatus(409);

        $this->assertSame($a->id, $ride->fresh()->driver_id);
    }

    public function test_alur_status_lengkap_dan_riwayat(): void
    {
        $passenger = $this->passenger();
        $driver = $this->driver();
        $ride = $this->rideFor($passenger);

        // Tidak bisa langsung "selesai" sebelum dijemput
        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/terima")->assertOk();
        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/selesai")->assertStatus(409);
        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/jemput")->assertOk();

        // Setelah dijemput, penumpang tidak bisa membatalkan
        $this->actingAs($passenger)->postJson("/penumpang/pesanan/{$ride->id}/batal", ['reason' => 'change_plan'])->assertStatus(409);

        $driver->update(['lat' => -6.2088, 'lng' => 106.8456]); // sampai di tujuan
        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/selesai")
            ->assertOk()->assertJsonPath('active.status', 'completed');

        $this->actingAs($driver)->get('/riwayat')->assertOk()->assertSee('Rp 14.000');
    }

    public function test_penumpang_bisa_batal_saat_mencari(): void
    {
        $passenger = $this->passenger();
        $ride = $this->rideFor($passenger);

        $this->actingAs($this->passenger())->postJson("/penumpang/pesanan/{$ride->id}/batal", ['reason' => 'change_plan'])->assertNotFound();
        $this->actingAs($passenger)->postJson("/penumpang/pesanan/{$ride->id}/batal", ["reason" => "change_plan"])
            ->assertOk()->assertJsonPath('ride.status', 'cancelled');
    }

    public function test_driver_melihat_pesanan_terdekat_saja(): void
    {
        $passenger = $this->passenger();
        $near = $this->rideFor($passenger);
        Ride::create([ // Bandung, jauh
            'passenger_id' => $this->passenger()->id,
            'pickup_lat' => -6.9175, 'pickup_lng' => 107.6191,
            'dest_lat' => -6.93, 'dest_lng' => 107.62,
            'distance_km' => 2, 'price' => 10000, 'status' => Ride::SEARCHING,
        ]);

        $res = $this->actingAs($this->driver())->getJson('/driver/pesanan')->assertOk();
        $this->assertSame([$near->id], array_column($res->json('nearby'), 'id'));
    }

    private function completedRide(User $passenger, User $driver): Ride
    {
        $ride = $this->rideFor($passenger);
        $ride->update(['driver_id' => $driver->id, 'status' => Ride::COMPLETED, 'completed_at' => now()]);

        return $ride;
    }

    public function test_penumpang_bisa_memberi_rating_dan_ulasan(): void
    {
        $passenger = $this->passenger();
        $driver = $this->driver();
        $ride = $this->completedRide($passenger, $driver);

        $this->actingAs($passenger)->postJson("/penumpang/pesanan/{$ride->id}/nilai", [
            'rating' => 5, 'review' => '  Ramah dan hati-hati  ',
        ])->assertOk()
            ->assertJsonPath('ride.rating', 5)
            ->assertJsonPath('ride.review', 'Ramah dan hati-hati')
            ->assertJsonPath('ride.can_rate', false)
            ->assertJsonPath('ride.driver.rating.count', 1);

        $this->assertNotNull($ride->fresh()->rated_at);
    }

    public function test_rating_hanya_sekali_dan_hanya_untuk_perjalanan_selesai(): void
    {
        $passenger = $this->passenger();
        $driver = $this->driver();

        // Belum selesai: ditolak
        $ongoing = $this->rideFor($passenger);
        $ongoing->update(['driver_id' => $driver->id, 'status' => Ride::PICKED_UP]);
        $this->actingAs($passenger)->postJson("/penumpang/pesanan/{$ongoing->id}/nilai", ['rating' => 4])
            ->assertStatus(409);

        // Selesai: boleh sekali, kiriman kedua ditolak dan nilai pertama tetap
        $ride = $this->completedRide($this->passenger(), $driver);
        $owner = $ride->passenger;
        $this->actingAs($owner)->postJson("/penumpang/pesanan/{$ride->id}/nilai", ['rating' => 4])->assertOk();
        $this->actingAs($owner)->postJson("/penumpang/pesanan/{$ride->id}/nilai", ['rating' => 1])->assertStatus(409);
        $this->assertSame(4, $ride->fresh()->rating);
    }

    public function test_rating_tidak_bisa_untuk_pesanan_orang_lain_dan_harus_1_sampai_5(): void
    {
        $passenger = $this->passenger();
        $ride = $this->completedRide($passenger, $this->driver());

        $this->actingAs($this->passenger())->postJson("/penumpang/pesanan/{$ride->id}/nilai", ['rating' => 5])
            ->assertNotFound();
        $this->actingAs($this->driver())->postJson("/penumpang/pesanan/{$ride->id}/nilai", ['rating' => 5])
            ->assertForbidden();

        $this->actingAs($passenger)->postJson("/penumpang/pesanan/{$ride->id}/nilai", ['rating' => 6])
            ->assertJsonValidationErrors('rating');
        $this->actingAs($passenger)->postJson("/penumpang/pesanan/{$ride->id}/nilai", ['rating' => 0])
            ->assertJsonValidationErrors('rating');
        $this->actingAs($passenger)->postJson("/penumpang/pesanan/{$ride->id}/nilai", [
            'rating' => 3, 'review' => str_repeat('a', 501),
        ])->assertJsonValidationErrors('review');

        $this->assertNull($ride->fresh()->rating);
    }

    public function test_rata_rata_rating_driver_dan_tampil_di_riwayat(): void
    {
        $driver = $this->driver();
        foreach ([5, 4, 4] as $stars) {
            $passenger = $this->passenger();
            $ride = $this->completedRide($passenger, $driver);
            $this->actingAs($passenger)->post("/penumpang/pesanan/{$ride->id}/nilai", [
                'rating' => $stars, 'review' => "Bintang {$stars}",
            ])->assertRedirect()->assertSessionHas('success');
        }

        $this->assertSame(['avg' => 4.3, 'count' => 3], $driver->ratingSummary());

        $this->actingAs($driver)->get('/riwayat')->assertOk()
            ->assertSee('Rating kamu')->assertSee('4,3')->assertSee('dari 3 penilaian')
            ->assertSee('Bintang 5');
        $this->actingAs($driver)->get('/driver')->assertOk()->assertSee('4,3');
    }

    public function test_riwayat_penumpang_menampilkan_form_rating_untuk_yang_belum_dinilai(): void
    {
        $passenger = $this->passenger();
        $ride = $this->completedRide($passenger, $this->driver());

        $this->actingAs($passenger)->get('/riwayat')->assertOk()
            ->assertSee(route('passenger.rides.rate', $ride), false);

        $ride->update(['rating' => 5, 'rated_at' => now()]);

        $this->actingAs($passenger)->get('/riwayat')->assertOk()
            ->assertDontSee(route('passenger.rides.rate', $ride), false);
    }

    public function test_daftar_di_web_menolak_nomor_hp_yang_bukan_nomor(): void
    {
        $data = ['name' => ' Budi ', 'email' => 'budi@test.id', 'role' => 'passenger',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'];

        foreach (['bukan nomor', '0812', '08123456789012345678901'] as $phone) {
            $this->post('/daftar', $data + ['phone' => $phone])->assertSessionHasErrors('phone');
        }
        $this->assertDatabaseMissing('users', ['email' => 'budi@test.id']);

        $this->post('/daftar', $data + ['phone' => '+62 812-3456-7890'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'budi@test.id', 'name' => 'Budi', 'phone' => '+62 812-3456-7890']);
    }
}
