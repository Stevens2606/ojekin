<?php

namespace Tests\Feature;

use App\Models\Ride;
use App\Models\User;
use App\Services\CancellationPolicy;
use App\Services\Payment\Wallet;
use App\Services\RideDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Pesanan ditawarkan bergiliran: driver terdekat dulu, pindah tiap 15 detik. */
class DispatchTest extends TestCase
{
    use RefreshDatabase;

    private const PICKUP = ['lat' => -6.1754, 'lng' => 106.8272];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
    }

    /** Driver online sejauh kira-kira $km di utara titik jemput. */
    private function driver(float $km, array $attrs = []): User
    {
        return User::factory()->create($attrs + [
            'role' => 'driver', 'vehicle_plate' => 'B 1', 'is_online' => true,
            'lat' => self::PICKUP['lat'] + $km / 111, 'lng' => self::PICKUP['lng'],
        ]);
    }

    private function order(): Ride
    {
        $id = $this->actingAs(User::factory()->create(['role' => 'passenger']))->postJson('/penumpang/pesan', [
            'pickup_lat' => self::PICKUP['lat'], 'pickup_lng' => self::PICKUP['lng'],
            'dest_lat' => -6.2088, 'dest_lng' => 106.8456,
        ])->assertCreated()->json('ride.id');

        return Ride::findOrFail($id);
    }

    private function feed(User $driver): array
    {
        return $this->actingAs($driver)->getJson('/driver/pesanan')->assertOk()->json('nearby');
    }

    private function accept(User $driver, Ride $ride)
    {
        return $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/terima");
    }

    public function test_hanya_driver_terdekat_yang_ditawari_dulu(): void
    {
        $far = $this->driver(3);
        $near = $this->driver(1);
        $ride = $this->order();

        $this->assertSame([], $this->feed($far));
        $this->accept($far, $ride)->assertStatus(409)
            ->assertJsonPath('message', 'Pesanan ini sedang ditawarkan ke driver lain.');

        $offer = $this->feed($near);
        $this->assertCount(1, $offer);
        $this->assertSame(15, $offer[0]['offer_seconds_left']);
        $this->accept($near, $ride)->assertOk()->assertJsonPath('active.driver.id', $near->id);
    }

    public function test_setelah_15_detik_pindah_ke_driver_berikutnya(): void
    {
        $near = $this->driver(1);
        $next = $this->driver(2);
        $ride = $this->order();

        $this->travel(14)->seconds();
        $this->assertSame([], $this->feed($next));
        $this->assertSame(1, $this->feed($near)[0]['offer_seconds_left']);

        $this->travel(1)->seconds();
        $this->accept($near, $ride)->assertStatus(409)
            ->assertJsonPath('message', 'Waktu tawaranmu sudah habis. Pesanan diteruskan ke driver lain.');
        $this->assertSame(15, $this->feed($next)[0]['offer_seconds_left']);
        $this->assertSame([], $this->feed($near));
        $this->accept($next, $ride)->assertOk();
    }

    public function test_setelah_semua_ditawari_pesanan_terbuka_untuk_semua(): void
    {
        $a = $this->driver(1);
        $b = $this->driver(2);
        $ride = $this->order();
        foreach ([1, 2] as $_) {
            $this->travel(15)->seconds();
            RideDispatcher::advanceAll();
        }

        foreach ([$a, $b] as $driver) {
            $item = $this->feed($driver)[0];
            $this->assertSame($ride->id, $item['id']);
            $this->assertNull($item['offer_seconds_left']);
        }
        $this->accept($a, $ride)->assertOk();
    }

    public function test_tanpa_driver_di_sekitar_pesanan_langsung_terbuka(): void
    {
        $this->driver(50);
        $ride = $this->order();

        $this->assertTrue($ride->open_to_all);
        $this->assertCount(1, $this->feed($this->driver(1)));
    }

    public function test_driver_yang_tidak_memenuhi_syarat_dilewati(): void
    {
        $this->driver(0.1, ['is_online' => false]);
        $this->driver(0.2, ['status' => User::STATUS_PENDING]);
        $this->driver(0.3, ['location_updated_at' => now()->subHour()]);
        $debtor = $this->driver(0.4);
        Wallet::post($debtor->id, -60000, 'commission', 'Komisi');
        $busy = $this->driver(0.5);
        Ride::create([
            'passenger_id' => User::factory()->create(['role' => 'passenger'])->id, 'driver_id' => $busy->id,
            'pickup_lat' => -6.17, 'pickup_lng' => 106.82, 'dest_lat' => -6.2, 'dest_lng' => 106.84,
            'distance_km' => 4, 'price' => 10000, 'status' => Ride::PICKED_UP,
        ]);
        $ok = $this->driver(5);

        $this->assertSame($ok->id, $this->order()->offered_driver_id);
    }

    public function test_satu_driver_tidak_mendapat_dua_tawaran_sekaligus(): void
    {
        $near = $this->driver(1);
        $next = $this->driver(2);
        $first = $this->order();
        $second = $this->order();
        $this->assertSame($near->id, $first->offered_driver_id);
        $this->assertSame($next->id, $second->offered_driver_id);

        // Semua sedang ditawari: pesanan ketiga menunggu giliran, tidak dibuka ke semua.
        $third = $this->order();
        $this->assertNull($third->offered_driver_id);
        $this->assertFalse($third->open_to_all);

        $this->accept($near, $first)->assertOk();
        $this->accept($next, $second)->assertOk();
        RideDispatcher::advanceAll();
        $this->assertTrue($third->fresh()->open_to_all);
    }

    public function test_penumpang_yang_menunggu_juga_memajukan_giliran(): void
    {
        $this->driver(1);
        $next = $this->driver(2);
        $ride = $this->order();

        $this->travel(15)->seconds();
        $this->actingAs($ride->passenger)->getJson('/penumpang/pesanan-aktif')->assertOk()
            ->assertJsonMissingPath('ride.offer_seconds_left');
        $this->assertSame($next->id, $ride->fresh()->offered_driver_id);
    }

    public function test_dua_proses_bersamaan_hanya_memindahkan_giliran_sekali(): void
    {
        $this->driver(1);
        $second = $this->driver(2);
        $this->driver(3);
        $ride = $this->order();
        $this->travel(15)->seconds();

        $stale = $ride->fresh(); // dibaca proses lain sebelum giliran dipindah
        RideDispatcher::advance($ride->fresh());
        RideDispatcher::advance($stale);

        $this->assertSame($second->id, $ride->fresh()->offered_driver_id);
        $this->assertDatabaseCount('ride_offers', 2);
    }

    public function test_pesanan_batal_tidak_ditawarkan_lagi(): void
    {
        $near = $this->driver(1);
        $next = $this->driver(2);
        $ride = $this->order();
        $reason = array_key_first(CancellationPolicy::PASSENGER_REASONS);
        $this->actingAs($ride->passenger)->postJson("/penumpang/pesanan/{$ride->id}/batal", ['reason' => $reason])->assertOk();

        $this->assertSame([], $this->feed($near));
        $this->travel(15)->seconds();
        RideDispatcher::advanceAll();
        $this->assertSame([], $this->feed($next));
        $this->assertSame($near->id, $ride->fresh()->offered_driver_id);
    }

    public function test_giliran_hanya_dijalankan_satu_proses_pada_satu_waktu(): void
    {
        $near = $this->driver(1);
        $next = $this->driver(2);
        $ride = $this->order();
        $this->travel(15)->seconds();

        $lock = Cache::lock(RideDispatcher::LOCK, 10);
        $this->assertTrue($lock->get());
        RideDispatcher::advanceAll();
        $this->assertSame($near->id, $ride->fresh()->offered_driver_id);

        $lock->release();
        RideDispatcher::advanceAll();
        $this->assertSame($next->id, $ride->fresh()->offered_driver_id);
    }

    public function test_simulasi_tidak_menuju_pesanan_yang_ditawarkan_ke_driver_lain(): void
    {
        $near = $this->driver(1);
        $far = $this->driver(50);
        $ride = $this->order();

        $this->actingAs($far)->getJson('/driver/simulasi/pesanan-terdekat')->assertOk()->assertJsonPath('ride', null);
        $this->actingAs($near)->getJson('/driver/simulasi/pesanan-terdekat')->assertJsonPath('ride.id', $ride->id);
    }

    public function test_lama_tawaran_bisa_diatur(): void
    {
        config(['ojekin.dispatch.offer_seconds' => 30]);
        $near = $this->driver(1);
        $this->order();

        $this->assertSame(30, $this->feed($near)[0]['offer_seconds_left']);
    }
}
