<?php

namespace Tests\Feature;

use App\Models\Ride;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeTest extends TestCase
{
    use RefreshDatabase;

    private function ride(User $p, array $attrs = []): Ride
    {
        return Ride::create($attrs + [
            'passenger_id' => $p->id,
            'pickup_lat' => 2.38, 'pickup_lng' => 99.14, 'pickup_address' => 'IT Del',
            'dest_lat' => 2.40, 'dest_lng' => 99.15, 'dest_address' => 'Pasar Balige',
            'distance_km' => 3, 'price' => 10000, 'status' => Ride::COMPLETED, 'completed_at' => now(),
        ]);
    }

    public function test_beranda_penumpang_berisi_layanan_tujuan_terakhir_dan_pengingat_rating(): void
    {
        $p = User::factory()->create(['role' => 'passenger', 'name' => 'Budi Penumpang']);
        $d = User::factory()->create(['role' => 'driver', 'name' => 'Andi Driver', 'vehicle_plate' => 'B 1']);
        $this->ride($p, ['driver_id' => $d->id, 'price' => 12500]);

        $this->actingAs($p)->get('/penumpang')->assertOk()
            ->assertSee('Mau ke mana hari ini?')
            ->assertSee('Budi')
            ->assertSee('Pasar Balige')                              // tujuan terakhir
            ->assertSee('tujuan_lat=2.4', false)                     // tautan pesan lagi
            ->assertSee('Bagaimana perjalananmu bersama Andi?')      // pengingat rating
            ->assertSee('Rp 12.500')                                 // pengeluaran bulan ini
            ->assertDontSee('id="map"', false);                      // bukan peta besar lagi
    }

    public function test_beranda_penumpang_menampilkan_pesanan_berjalan(): void
    {
        $p = User::factory()->create(['role' => 'passenger']);
        $ride = $this->ride($p, ['status' => Ride::SEARCHING, 'completed_at' => null]);

        $this->actingAs($p)->get('/penumpang')->assertSee("Pesanan #{$ride->id} sedang berjalan");
    }

    public function test_peta_pemesanan_bisa_diisi_tujuan_dari_beranda(): void
    {
        $p = User::factory()->create(['role' => 'passenger']);

        $this->actingAs($p)->get('/penumpang/pesan-ojek?tujuan_lat=2.4&tujuan_lng=99.15&tujuan=Pasar%20Balige')
            ->assertOk()->assertSee('id="map"', false)
            ->assertSee('"address":"Pasar Balige"', false);

        // Koordinat ngawur diabaikan
        $this->actingAs($p)->get('/penumpang/pesan-ojek?tujuan_lat=999&tujuan_lng=abc')
            ->assertOk()->assertSee('prefillDest: null', false);
    }

    public function test_beranda_driver_berisi_pendapatan_hari_ini_dan_peta_kerja_terpisah(): void
    {
        $p = User::factory()->create(['role' => 'passenger', 'name' => 'Lina']);
        $d = User::factory()->create(['role' => 'driver', 'vehicle_plate' => 'BK 9 ZZ']);
        $this->ride($p, ['driver_id' => $d->id, 'price' => 15000]);
        $this->ride($p, ['driver_id' => $d->id, 'price' => 20000, 'completed_at' => now()->subDays(40)]);

        $this->actingAs($d)->get('/driver')->assertOk()
            ->assertSee('Rp 15.000')          // hanya hari ini
            ->assertSee('Lina')
            ->assertSee('Buka peta kerja')
            ->assertDontSee('id="map"', false);

        $this->actingAs($d)->get('/driver/peta')->assertOk()->assertSee('id="map"', false);
    }

    public function test_driver_menunggu_verifikasi_saklarnya_nonaktif(): void
    {
        $d = User::factory()->create(['role' => 'driver', 'vehicle_plate' => 'B 1', 'status' => 'pending']);

        $this->actingAs($d)->get('/driver')->assertOk()
            ->assertSee('sedang diverifikasi admin')
            ->assertSee('id="online-switch"  disabled', false);
    }
}
