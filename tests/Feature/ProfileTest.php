<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function passenger(): User
    {
        return User::factory()->create(['role' => 'passenger', 'name' => 'Budi Penumpang', 'phone' => '081200000001']);
    }

    private function driver(): User
    {
        return User::factory()->create(['role' => 'driver', 'name' => 'Andi Driver', 'vehicle_plate' => 'B 1 AB', 'phone' => '081200000002']);
    }

    private function ride(User $p, User $d, array $attrs = []): Ride
    {
        return Ride::create($attrs + [
            'passenger_id' => $p->id, 'driver_id' => $d->id,
            'pickup_lat' => -6.17, 'pickup_lng' => 106.82, 'dest_lat' => -6.2, 'dest_lng' => 106.84,
            'distance_km' => 5, 'price' => 12500, 'status' => Ride::COMPLETED,
        ]);
    }

    public function test_halaman_profil_saya_dan_ubah_data(): void
    {
        $driver = $this->driver();

        $this->actingAs($driver)->get('/profil')->assertOk()->assertSee('Andi Driver')->assertSee('B 1 AB');

        $this->actingAs($driver)->put('/profil', ['name' => 'Andi S', 'phone' => '0813 1111 2222', 'vehicle_plate' => 'bk 9 xy'])
            ->assertRedirect('/profil')->assertSessionHas('success');
        $this->assertSame('BK 9 XY', $driver->fresh()->vehicle_plate);

        $this->actingAs($driver)->put('/profil', ['name' => 'Andi', 'phone' => '0813', 'vehicle_plate' => ''])
            ->assertSessionHasErrors(['phone', 'vehicle_plate']);
    }

    public function test_penumpang_tidak_punya_plat_dan_bisa_ganti_password(): void
    {
        $p = $this->passenger();

        $this->actingAs($p)->put('/profil', ['name' => 'Budi', 'phone' => '081299998888', 'vehicle_plate' => 'B 2 C'])->assertRedirect();
        $this->assertNull($p->fresh()->vehicle_plate);

        $this->actingAs($p)->put('/profil/password', ['current_password' => 'salah', 'password' => 'barubaru1', 'password_confirmation' => 'barubaru1'])
            ->assertSessionHasErrorsIn('password', 'current_password');
        $this->actingAs($p)->put('/profil/password', ['current_password' => 'password', 'password' => 'barubaru1', 'password_confirmation' => 'barubaru1'])
            ->assertSessionHas('success');
        $this->assertTrue(password_verify('barubaru1', $p->fresh()->password));
    }

    public function test_profil_driver_terlihat_oleh_penumpangnya_lengkap_dengan_ulasan(): void
    {
        $p = $this->passenger();
        $d = $this->driver();
        $this->ride($p, $d, ['rating' => 5, 'review' => 'Mantap', 'rated_at' => now()]);
        $this->ride($p, $d, ['rating' => 4, 'rated_at' => now()]);

        $this->actingAs($p)->getJson("/pengguna/{$d->id}")->assertOk()
            ->assertJsonPath('profile.name', 'Andi Driver')
            ->assertJsonPath('profile.vehicle_plate', 'B 1 AB')
            ->assertJsonPath('profile.completed_trips', 2)
            ->assertJsonPath('profile.rating.avg', 4.5)
            ->assertJsonPath('profile.rating_breakdown.5', 1)
            ->assertJsonPath('profile.reviews.0.by', 'Budi')
            ->assertJsonMissingPath('profile.email')
            ->assertJsonMissingPath('profile.phone');
    }

    public function test_profil_penumpang_terlihat_oleh_drivernya(): void
    {
        $p = $this->passenger();
        $d = $this->driver();
        $this->ride($p, $d, ['status' => Ride::ACCEPTED]);
        $this->ride($p, $d, ['status' => Ride::CANCELLED]);

        $this->actingAs($d)->getJson("/pengguna/{$p->id}")->assertOk()
            ->assertJsonPath('profile.role', 'passenger')
            ->assertJsonPath('profile.cancelled_trips', 1);
    }

    public function test_profil_tidak_bisa_dilihat_orang_yang_tidak_satu_perjalanan(): void
    {
        $d = $this->driver();
        $this->getJson("/pengguna/{$d->id}")->assertUnauthorized();
        $this->actingAs($this->passenger())->getJson("/pengguna/{$d->id}")->assertNotFound();
    }

    public function test_profil_driver_menampilkan_pendapatan_bersih_sama_dengan_riwayat(): void
    {
        $p = $this->passenger();
        $d = $this->driver();
        $this->ride($p, $d, ['price' => 10000, 'commission' => 1000, 'driver_earning' => 9000]);
        $this->ride($p, $d, ['price' => 12500]); // pesanan lama sebelum ada komisi: harga penuh

        $this->actingAs($d)->get('/profil')->assertOk()
            ->assertSee('Total pendapatan bersih')->assertSee('Rp 21.500')->assertDontSee('Rp 22.500');
        $this->actingAs($d)->get('/riwayat')->assertOk()->assertSee('Rp 21.500');
        $this->actingAs($p)->get('/profil')->assertOk()->assertSee('Rp 22.500');
    }

    public function test_ganti_password_di_web_mengeluarkan_aplikasi_di_hp(): void
    {
        $p = $this->passenger();
        $other = $this->driver();
        $phone = ApiToken::issue($p, 'HP');
        ApiToken::issue($other, 'HP lain');

        // Password lama salah: HP tetap login
        $this->actingAs($p)->put('/profil/password', ['current_password' => 'salah', 'password' => 'barubaru1', 'password_confirmation' => 'barubaru1']);
        $this->assertSame(1, $p->apiTokens()->count());

        $this->actingAs($p)->put('/profil/password', ['current_password' => 'password', 'password' => 'barubaru1', 'password_confirmation' => 'barubaru1'])
            ->assertSessionHas('success');
        $this->assertAuthenticatedAs($p);
        $this->assertSame(0, $p->apiTokens()->count());
        $this->assertSame(1, $other->apiTokens()->count());

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$phone}"])->assertUnauthorized();
    }
}
