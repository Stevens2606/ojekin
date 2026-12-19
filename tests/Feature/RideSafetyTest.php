<?php

namespace Tests\Feature;

use App\Models\Ride;
use App\Models\User;
use App\Services\Payment\RidePayment;
use App\Services\Payment\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Privasi nomor HP, pengecekan posisi driver, dan pesanan berjalan saat akun diblokir. */
class RideSafetyTest extends TestCase
{
    use RefreshDatabase;

    private const PICKUP = ['lat' => -6.1754, 'lng' => 106.8272];

    private const DEST = ['lat' => -6.2088, 'lng' => 106.8456];

    private const MEDAN = ['lat' => 3.5952, 'lng' => 98.6722];

    private function passenger(): User
    {
        return User::factory()->create(['role' => 'passenger', 'phone' => '081200000001']);
    }

    private function driver(array $attrs = []): User
    {
        return User::factory()->create($attrs + self::PICKUP + [
            'role' => 'driver', 'vehicle_plate' => 'B 1 AB', 'phone' => '081200000002', 'is_online' => true,
        ]);
    }

    private function ride(array $attrs = []): Ride
    {
        return Ride::create($attrs + [
            'passenger_id' => $attrs['passenger_id'] ?? $this->passenger()->id,
            'pickup_lat' => self::PICKUP['lat'], 'pickup_lng' => self::PICKUP['lng'],
            'dest_lat' => self::DEST['lat'], 'dest_lng' => self::DEST['lng'],
            'distance_km' => 5.5, 'price' => 14000, 'status' => Ride::SEARCHING,
        ]);
    }

    private function suspend(User $user)
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post("/admin/pengguna/{$user->id}/status", ['action' => 'suspend', 'reason' => 'Banyak keluhan']);
    }

    public function test_nomor_hp_penumpang_baru_terlihat_setelah_pesanan_diterima(): void
    {
        $driver = $this->driver();
        $ride = $this->ride();

        $nearby = $this->actingAs($driver)->getJson('/driver/pesanan')->assertOk()->json('nearby.0');
        $this->assertSame($ride->id, $nearby['id']);
        $this->assertNotEmpty($nearby['passenger']['name']);
        $this->assertArrayNotHasKey('phone', $nearby['passenger']);

        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/terima")->assertOk()
            ->assertJsonPath('active.passenger.phone', '081200000001');
    }

    public function test_driver_di_luar_radius_tidak_bisa_menerima(): void
    {
        $ride = $this->ride();

        $this->actingAs($this->driver(self::MEDAN))->postJson("/driver/pesanan/{$ride->id}/terima")->assertStatus(422);
        $this->assertSame(Ride::SEARCHING, $ride->fresh()->status);
    }

    public function test_driver_tanpa_posisi_tidak_bisa_menerima(): void
    {
        $ride = $this->ride();

        $this->actingAs($this->driver(['lat' => null, 'lng' => null]))
            ->postJson("/driver/pesanan/{$ride->id}/terima")->assertStatus(422);
        $this->assertNull($ride->fresh()->driver_id);
    }

    public function test_driver_harus_di_titik_jemput_untuk_menjemput(): void
    {
        $driver = $this->driver(self::MEDAN);
        $ride = $this->ride(['driver_id' => $driver->id, 'status' => Ride::ACCEPTED]);

        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/jemput")->assertStatus(422);
        $this->assertSame(Ride::ACCEPTED, $ride->fresh()->status);

        $driver->update(self::PICKUP);
        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/jemput")->assertOk();
    }

    public function test_driver_harus_di_dekat_tujuan_untuk_menyelesaikan(): void
    {
        $driver = $this->driver();
        $ride = $this->ride(['driver_id' => $driver->id, 'status' => Ride::PICKED_UP]);

        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/selesai")->assertStatus(422);
        $this->assertSame(Ride::PICKED_UP, $ride->fresh()->status);
        $this->assertSame(0, Wallet::balance($driver->id)); // komisi belum dipotong

        $driver->update(self::DEST);
        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/selesai")->assertOk();
    }

    public function test_perjalanan_bisa_diselesaikan_jauh_dari_tujuan_setelah_waktu_tempuh_wajar(): void
    {
        $driver = $this->driver();
        // 5,5 km dengan 25 km/jam = 13 menit
        $ride = $this->ride(['driver_id' => $driver->id, 'status' => Ride::PICKED_UP, 'picked_up_at' => now()]);

        $this->travel(12)->minutes();
        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/selesai")->assertStatus(422);

        $this->travel(2)->minutes();
        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/selesai")->assertOk();
    }

    public function test_pesanan_yang_sudah_diambil_tetap_dijawab_sudah_diambil(): void
    {
        $ride = $this->ride(['driver_id' => $this->driver()->id, 'status' => Ride::ACCEPTED]);

        $this->actingAs($this->driver(self::MEDAN))->postJson("/driver/pesanan/{$ride->id}/terima")->assertStatus(409);
    }

    public function test_driver_lain_tidak_mendapat_info_jarak_pesanan(): void
    {
        $ride = $this->ride(['driver_id' => $this->driver()->id, 'status' => Ride::ACCEPTED]);

        $this->actingAs($this->driver(self::MEDAN))->postJson("/driver/pesanan/{$ride->id}/jemput")->assertStatus(409);
    }

    public function test_blokir_driver_membatalkan_pesanan_berjalan_dan_mengembalikan_saldo(): void
    {
        foreach ([Ride::ACCEPTED, Ride::PICKED_UP] as $status) {
            $passenger = $this->passenger();
            $driver = $this->driver();
            Wallet::post($passenger->id, 20000, 'topup', 'tes');
            $ride = $this->ride([
                'passenger_id' => $passenger->id, 'driver_id' => $driver->id,
                'status' => $status, 'payment_method' => RidePayment::WALLET,
            ]);
            DB::transaction(fn () => RidePayment::hold($ride));
            $this->assertSame(6000, Wallet::balance($passenger->id));

            $this->suspend($driver)->assertSessionHas('success');

            $ride->refresh();
            $this->assertSame(Ride::CANCELLED, $ride->status);
            $this->assertSame('admin', $ride->cancelled_by);
            // Alasan blokir bersifat internal, tidak ditampilkan ke penumpang
            $this->assertStringNotContainsString('Banyak keluhan', $ride->cancel_reason);
            $this->assertSame(20000, Wallet::balance($passenger->id));
            $this->assertSame(0, (int) $passenger->fresh()->cancel_fee_due);
        }
    }

    public function test_blokir_penumpang_membatalkan_pesanan_yang_belum_dijemput_saja(): void
    {
        $driver = $this->driver();
        $searching = $this->ride();
        $onTrip = $this->ride(['driver_id' => $driver->id, 'status' => Ride::PICKED_UP]);

        $this->suspend($searching->passenger);
        $this->suspend($onTrip->passenger);

        $this->assertSame(Ride::CANCELLED, $searching->fresh()->status);
        $this->assertSame(Ride::PICKED_UP, $onTrip->fresh()->status); // driver tetap bisa menyelesaikan
    }

    public function test_blokir_tidak_mengubah_pesanan_yang_sudah_selesai(): void
    {
        $driver = $this->driver();
        $done = $this->ride(['driver_id' => $driver->id, 'status' => Ride::COMPLETED, 'completed_at' => now()]);

        $this->suspend($driver);

        $this->assertSame(Ride::COMPLETED, $done->fresh()->status);
    }
}
