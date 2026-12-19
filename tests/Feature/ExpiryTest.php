<?php

namespace Tests\Feature;

use App\Models\Ride;
use App\Models\User;
use App\Services\Payment\RidePayment;
use App\Services\Payment\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pesanan yang terlalu lama mencari driver & driver yang posisinya sudah basi. */
class ExpiryTest extends TestCase
{
    use RefreshDatabase;

    private User $passenger;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->passenger = User::factory()->create(['role' => 'passenger']);
        $this->driver = User::factory()->create([
            'role' => 'driver', 'vehicle_plate' => 'B 1', 'is_online' => true,
            'lat' => -6.176, 'lng' => 106.828, 'location_updated_at' => now(),
        ]);
    }

    private function ride(array $attrs = []): Ride
    {
        return Ride::create($attrs + [
            'passenger_id' => $this->passenger->id,
            'pickup_lat' => -6.1754, 'pickup_lng' => 106.8272, 'dest_lat' => -6.2, 'dest_lng' => 106.84,
            'distance_km' => 3, 'price' => 10000, 'status' => Ride::SEARCHING,
        ]);
    }

    private function refreshDriverLocation(): void
    {
        $this->driver->update(['location_updated_at' => now()]);
    }

    public function test_penumpang_melihat_pesanan_dibatalkan_otomatis_dengan_alasannya(): void
    {
        $ride = $this->ride();
        $this->actingAs($this->passenger);

        $this->travel(14)->minutes();
        $this->getJson("/penumpang/pesanan-aktif?last_id={$ride->id}")->assertJsonPath('ride.status', Ride::SEARCHING);

        $this->travel(1)->minutes();
        $this->getJson("/penumpang/pesanan-aktif?last_id={$ride->id}")->assertOk()
            ->assertJsonPath('ride.status', Ride::CANCELLED)
            ->assertJsonPath('ride.cancelled_by', 'system')
            ->assertJsonPath('ride.cancel_reason', 'Tidak ada driver yang tersedia.')
            ->assertJsonPath('ride.cancel_fee', 0);
    }

    public function test_saldo_ojekinpay_kembali_sekali_saja(): void
    {
        Wallet::post($this->passenger->id, 50000, 'topup', 'Isi saldo');
        RidePayment::hold($this->ride(['payment_method' => RidePayment::WALLET]));
        $this->assertSame(40000, Wallet::balance($this->passenger->id));

        $this->travel(15)->minutes();
        $this->artisan('ojekin:batalkan-kedaluwarsa')->assertSuccessful();
        $this->artisan('ojekin:batalkan-kedaluwarsa')->assertSuccessful();

        $this->assertSame(50000, Wallet::balance($this->passenger->id));
    }

    public function test_pesanan_kedaluwarsa_tidak_ditawarkan_dan_tidak_bisa_diterima(): void
    {
        $ride = $this->ride();
        $this->travel(15)->minutes();
        $this->refreshDriverLocation();

        $this->actingAs($this->driver)->getJson('/driver/pesanan')->assertOk()->assertJsonCount(0, 'nearby');
        $this->getJson('/driver/simulasi/pesanan-terdekat')->assertJsonPath('ride', null);
        $this->postJson("/driver/pesanan/{$ride->id}/terima")->assertStatus(409);
        $this->assertNull($ride->fresh()->driver_id);
    }

    public function test_pesanan_yang_sudah_diterima_tidak_ikut_dibatalkan(): void
    {
        $ride = $this->ride(['status' => Ride::ACCEPTED, 'driver_id' => $this->driver->id, 'accepted_at' => now()]);

        $this->travel(3)->days();
        $this->artisan('ojekin:batalkan-kedaluwarsa')->assertSuccessful();

        $this->assertSame(Ride::ACCEPTED, $ride->fresh()->status);
    }

    public function test_penumpang_bisa_memesan_lagi_setelah_pesanan_lamanya_kedaluwarsa(): void
    {
        $old = $this->ride();
        $this->travel(15)->minutes();

        $this->actingAs($this->passenger)->postJson('/penumpang/pesan', [
            'pickup_lat' => -6.1754, 'pickup_lng' => 106.8272, 'dest_lat' => -6.2, 'dest_lng' => 106.84,
        ])->assertCreated();

        $this->assertSame(Ride::CANCELLED, $old->fresh()->status);
    }

    public function test_driver_dengan_posisi_basi_tidak_mendapat_pesanan(): void
    {
        $this->travel(3)->days();
        $ride = $this->ride();

        $this->actingAs($this->driver)->getJson('/driver/pesanan')->assertOk()
            ->assertJsonCount(0, 'nearby')->assertJsonPath('location_stale', true);
        $this->postJson("/driver/pesanan/{$ride->id}/terima")->assertStatus(422);

        $this->postJson('/driver/lokasi', ['lat' => -6.176, 'lng' => 106.828])->assertOk();
        $this->getJson('/driver/pesanan')->assertJsonCount(1, 'nearby')->assertJsonPath('location_stale', false);
        $this->postJson("/driver/pesanan/{$ride->id}/terima")->assertOk();
    }

    public function test_driver_tanpa_posisi_diminta_menyalakan_gps(): void
    {
        $this->driver->update(['lat' => null, 'lng' => null, 'location_updated_at' => null]);
        $this->ride();

        $this->actingAs($this->driver)->getJson('/driver/pesanan')
            ->assertJsonCount(0, 'nearby')->assertJsonPath('location_stale', true);
    }

    public function test_admin_hanya_menghitung_driver_yang_posisinya_masih_baru(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->getJson('/admin/peta-langsung')->assertJsonCount(1, 'drivers');
        $this->get('/admin')->assertViewHas('stats', fn ($s) => $s['drivers_online'] === 1);

        $this->travel(3)->days();
        $this->getJson('/admin/peta-langsung')->assertJsonCount(0, 'drivers');
        $this->get('/admin')->assertViewHas('stats', fn ($s) => $s['drivers_online'] === 0);

        // Driver yang sedang mengantar tetap terlihat supaya admin bisa menanganinya.
        $this->ride(['status' => Ride::PICKED_UP, 'driver_id' => $this->driver->id]);
        $this->getJson('/admin/peta-langsung')->assertJsonCount(1, 'drivers');
    }
}
