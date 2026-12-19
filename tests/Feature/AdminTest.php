<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'name' => 'Admin Ojekin']);
    }

    private function driver(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['role' => 'driver', 'vehicle_plate' => 'BK 1 AB', 'phone' => '0812']);
    }

    private function ride(array $attrs = []): Ride
    {
        return Ride::create($attrs + [
            'passenger_id' => User::factory()->create(['role' => 'passenger', 'name' => 'Budi'])->id,
            'pickup_lat' => -6.17, 'pickup_lng' => 106.82, 'pickup_address' => 'Monas',
            'dest_lat' => -6.2, 'dest_lng' => 106.84, 'dest_address' => 'Bundaran HI',
            'distance_km' => 4, 'price' => 10000, 'status' => Ride::SEARCHING,
        ]);
    }

    public function test_hanya_admin_yang_bisa_membuka_panel_admin(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role' => 'passenger']))->get('/admin')->assertRedirect('/penumpang');
        $this->actingAs($this->driver())->get('/admin/pengguna')->assertRedirect('/driver');

        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Dasbor admin');
        $this->actingAs($admin)->get('/admin/pengguna')->assertOk();
        $this->actingAs($admin)->get('/admin/pesanan')->assertOk();
        $this->actingAs($admin)->get('/admin/peta-langsung')->assertOk()->assertJsonStructure(['drivers', 'rides']);
    }

    public function test_admin_login_diarahkan_ke_dasbor_dan_tidak_bisa_lewat_api(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@tes.id']);

        $this->post('/login', ['email' => 'admin@tes.id', 'password' => 'password'])->assertRedirect('/admin');
        $this->postJson('/api/v1/login', ['email' => 'admin@tes.id', 'password' => 'password'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_driver_baru_menunggu_verifikasi_dan_tidak_bisa_online(): void
    {
        $this->post('/daftar', [
            'name' => 'Driver Baru', 'email' => 'baru@tes.id', 'phone' => '081233334444', 'role' => 'driver',
            'vehicle_plate' => 'bk 7 zz', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertRedirect('/driver');

        $driver = User::where('email', 'baru@tes.id')->first();
        $this->assertSame('pending', $driver->status);

        $this->actingAs($driver)->get('/driver')->assertOk()->assertSee('sedang diverifikasi admin');
        $this->actingAs($driver)->postJson('/driver/status', ['online' => true])->assertForbidden();
        $this->assertFalse($driver->fresh()->is_online);

        $ride = $this->ride();
        $driver->update(['is_online' => true]); // walau dipaksa online, tetap tidak bisa menerima
        $this->actingAs($driver)->postJson("/driver/pesanan/{$ride->id}/terima")->assertForbidden();
    }

    public function test_admin_menyetujui_driver_lalu_driver_bisa_online(): void
    {
        $driver = $this->driver(['status' => 'pending']);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin')->assertSee($driver->name);
        $this->actingAs($admin)->post("/admin/pengguna/{$driver->id}/status", ['action' => 'approve'])
            ->assertSessionHas('success');
        $this->assertSame('active', $driver->fresh()->status);

        $this->actingAs($driver->fresh())->postJson('/driver/status', ['online' => true])->assertOk();
    }

    public function test_tolak_dan_blokir_wajib_alasan_dan_mengeluarkan_pengguna(): void
    {
        $admin = $this->admin();
        $driver = $this->driver(['is_online' => true]);
        $token = ApiToken::issue($driver, 'hp');

        $this->actingAs($admin)->post("/admin/pengguna/{$driver->id}/status", ['action' => 'suspend'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)->post("/admin/pengguna/{$driver->id}/status", ['action' => 'suspend', 'reason' => 'Banyak keluhan'])
            ->assertSessionHas('success');
        $driver->refresh();
        $this->assertSame('suspended', $driver->status);
        $this->assertFalse($driver->is_online);
        $this->assertSame(0, $driver->apiTokens()->count()); // keluar dari aplikasi

        // Sesi web yang masih terbuka langsung dikeluarkan
        $this->actingAs($driver)->get('/driver')->assertRedirect('/login');
        $this->app['auth']->forgetGuards();
        // Login lagi ditolak, dengan alasannya
        $this->post('/login', ['email' => $driver->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->postJson('/api/v1/login', ['email' => $driver->email, 'password' => 'password'])
            ->assertJsonValidationErrors('email');
        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();

        // Aktifkan kembali
        $this->actingAs($admin)->post("/admin/pengguna/{$driver->id}/status", ['action' => 'activate'])->assertSessionHas('success');
        $this->assertSame('active', $driver->fresh()->status);
    }

    public function test_status_admin_tidak_bisa_diubah(): void
    {
        $admin = $this->admin();
        $other = $this->admin();

        $this->actingAs($admin)->post("/admin/pengguna/{$other->id}/status", ['action' => 'suspend', 'reason' => 'x'])
            ->assertSessionHas('error');
        $this->assertSame('active', $other->fresh()->status);
    }

    public function test_cari_dan_filter_pengguna_serta_pesanan(): void
    {
        $admin = $this->admin();
        $this->driver(['name' => 'Rudi Pending', 'email' => 'rudi@tes.id', 'status' => 'pending']);
        $this->driver(['name' => 'Sari Aktif']);
        $ride = $this->ride(['status' => Ride::COMPLETED, 'price' => 12500]);
        $this->ride(['status' => Ride::CANCELLED]);

        $this->actingAs($admin)->get('/admin/pengguna?role=driver&status=pending')->assertSee('Rudi Pending')->assertDontSee('Sari Aktif');
        $this->actingAs($admin)->get('/admin/pengguna?q=Sari')->assertSee('Sari Aktif')->assertDontSee('Rudi Pending');

        $this->actingAs($admin)->get('/admin/pesanan?status=completed')->assertOk()
            ->assertSee('#'.$ride->id)->assertSee('Rp 12.500');
        $this->actingAs($admin)->get('/admin/pesanan?q='.$ride->id)->assertSee('#'.$ride->id);
        $this->actingAs($admin)->get("/admin/pesanan/{$ride->id}")->assertOk()->assertSee('Linimasa');
        $this->actingAs($admin)->get("/admin/pengguna/{$ride->passenger_id}")->assertOk()->assertSee('#'.$ride->id);
    }

    public function test_admin_membatalkan_pesanan_macet(): void
    {
        $admin = $this->admin();
        $driver = $this->driver();
        $ride = $this->ride(['status' => Ride::ACCEPTED, 'driver_id' => $driver->id]);

        $this->actingAs($admin)->post("/admin/pesanan/{$ride->id}/batal", [])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/admin/pesanan/{$ride->id}/batal", ['reason' => 'Driver tidak bergerak'])
            ->assertSessionHas('success');

        $ride->refresh();
        $this->assertSame('cancelled', $ride->status);
        $this->assertSame('admin', $ride->cancelled_by);

        // Penumpang melihat alasannya
        $this->actingAs($ride->passenger)->getJson("/penumpang/pesanan-aktif?last_id={$ride->id}")
            ->assertJsonPath('ride.cancelled_by', 'admin')
            ->assertJsonPath('ride.cancel_reason', 'Driver tidak bergerak');

        // Pesanan yang sudah selesai tidak bisa dibatalkan
        $done = $this->ride(['status' => Ride::COMPLETED]);
        $this->actingAs($admin)->post("/admin/pesanan/{$done->id}/batal", ['reason' => 'x'])->assertSessionHas('error');
    }

    public function test_dasbor_menghitung_pendapatan_hari_ini(): void
    {
        $this->ride(['status' => Ride::COMPLETED, 'price' => 15000, 'completed_at' => now()]);
        $this->ride(['status' => Ride::COMPLETED, 'price' => 10000, 'completed_at' => now()->subDays(40)]);

        $this->actingAs($this->admin())->get('/admin')->assertOk()->assertSee('Rp 15.000');
    }
}
