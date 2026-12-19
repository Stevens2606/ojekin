<?php

namespace Tests\Feature;

use App\Models\Ride;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CancellationTest extends TestCase
{
    use RefreshDatabase;

    private User $passenger;
    private User $driver;

    private array $coords = [
        'pickup_lat' => -6.1754, 'pickup_lng' => 106.8272,
        'dest_lat' => -6.2088, 'dest_lng' => 106.8456,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->passenger = User::factory()->create(['role' => 'passenger']);
        // Driver ±1,5 km dari titik jemput
        $this->driver = User::factory()->create(['role' => 'driver', 'vehicle_plate' => 'B 1', 'is_online' => true, 'lat' => -6.162, 'lng' => 106.827]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function acceptedRide(): Ride
    {
        $id = $this->actingAs($this->passenger)->postJson('/penumpang/pesan', $this->coords)->json('ride.id');
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$id}/terima")->assertOk();

        return Ride::find($id);
    }

    private function cancel(Ride $ride, string $reason = 'change_plan')
    {
        return $this->actingAs($this->passenger)->postJson("/penumpang/pesanan/{$ride->id}/batal", ['reason' => $reason]);
    }

    public function test_alasan_wajib(): void
    {
        $ride = $this->acceptedRide();
        $this->actingAs($this->passenger)->postJson("/penumpang/pesanan/{$ride->id}/batal")->assertJsonValidationErrors('reason');
        $this->cancel($ride, 'ngawur')->assertJsonValidationErrors('reason');
    }

    public function test_gratis_dalam_2_menit_pertama(): void
    {
        $ride = $this->acceptedRide();
        $this->actingAs($this->passenger)->getJson("/penumpang/pesanan-aktif?last_id={$ride->id}")
            ->assertJsonPath('ride.cancel_policy.free', true);

        Carbon::setTestNow(now()->addSeconds(90));
        $this->cancel($ride, 'wrong_pickup')->assertOk()->assertJsonPath('fee', 0)
            ->assertJsonPath('ride.cancel_reason', 'Salah titik jemput');
        $this->assertSame(0, $this->passenger->fresh()->cancel_fee_due);
    }

    public function test_lewat_2_menit_kena_biaya_dan_ditagih_di_pesanan_berikutnya(): void
    {
        $ride = $this->acceptedRide();
        Carbon::setTestNow(now()->addMinutes(3));

        $this->actingAs($this->passenger)->getJson("/penumpang/pesanan-aktif?last_id={$ride->id}")
            ->assertJsonPath('ride.cancel_policy.free', false)
            ->assertJsonPath('ride.cancel_policy.fee', 5000);

        $this->cancel($ride)->assertOk()->assertJsonPath('fee', 5000);
        $this->assertSame(5000, $this->passenger->fresh()->cancel_fee_due);
        $this->assertSame(5000, $ride->fresh()->cancel_fee);

        // Estimasi berikutnya menampilkan biaya tertunda
        $this->actingAs($this->passenger)->postJson('/penumpang/estimasi', $this->coords)
            ->assertJsonPath('pending_fee', 5000)->assertJsonPath('total', 19000);

        // Pesanan berikutnya menagih biaya itu, lalu utangnya lunas
        $this->actingAs($this->passenger)->postJson('/penumpang/pesan', $this->coords)->assertCreated()
            ->assertJsonPath('ride.extra_fee', 5000)->assertJsonPath('ride.price', 19000);
        $this->assertSame(0, $this->passenger->fresh()->cancel_fee_due);
    }

    public function test_gratis_bila_driver_terlambat(): void
    {
        $ride = $this->acceptedRide();
        $this->assertNotNull($ride->pickup_eta_at);

        // Lewat perkiraan tiba + 5 menit toleransi, driver belum sampai
        Carbon::setTestNow($ride->pickup_eta_at->copy()->addMinutes(6));
        $this->cancel($ride, 'driver_late')->assertOk()->assertJsonPath('fee', 0);
    }

    public function test_setelah_driver_tiba_pembatalan_berbayar(): void
    {
        $ride = $this->acceptedRide();
        // Driver harus benar-benar dekat titik jemput
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$ride->id}/tiba")->assertStatus(422);
        $this->driver->update(['lat' => -6.1755, 'lng' => 106.8273]);
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$ride->id}/tiba")->assertOk()
            ->assertJsonPath('active.arrived', true)
            ->assertJsonPath('active.status_label', 'Driver sudah tiba di titik jemput');

        $this->cancel($ride)->assertOk()->assertJsonPath('fee', 5000);
    }

    public function test_driver_batal_penumpang_tidak_datang_setelah_menunggu(): void
    {
        $ride = $this->acceptedRide();
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$ride->id}/batal")->assertStatus(409); // belum tiba

        $this->driver->update(['lat' => -6.1755, 'lng' => 106.8273]);
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$ride->id}/tiba")->assertOk();
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$ride->id}/batal")->assertStatus(409); // belum 5 menit

        Carbon::setTestNow(now()->addMinutes(5)->addSecond());
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$ride->id}/batal")->assertOk();

        $ride->refresh();
        $this->assertSame('cancelled', $ride->status);
        $this->assertSame('driver', $ride->cancelled_by);
        $this->assertSame('Penumpang tidak datang', $ride->cancel_reason);
        $this->assertSame(5000, $this->passenger->fresh()->cancel_fee_due);

        // Driver lain / penumpang tidak bisa memakai aksi ini
        $other = User::factory()->create(['role' => 'driver', 'vehicle_plate' => 'B 2']);
        $this->actingAs($other)->postJson("/driver/pesanan/{$ride->id}/batal")->assertNotFound();
    }

    public function test_tidak_bisa_batal_setelah_dijemput(): void
    {
        $ride = $this->acceptedRide();
        $this->driver->update(['lat' => -6.1755, 'lng' => 106.8273]);
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$ride->id}/jemput")->assertOk();
        $this->cancel($ride)->assertStatus(409);
    }
}
