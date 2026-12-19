<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private array $coords = [
        'pickup_lat' => -6.1754, 'pickup_lng' => 106.8272, 'pickup_address' => 'Monas',
        'dest_lat' => -6.2088, 'dest_lng' => 106.8456, 'dest_address' => 'Bundaran HI',
    ];

    private function user(string $role, array $attrs = []): User
    {
        return User::factory()->create($attrs + [
            'role' => $role,
            'phone' => '081200000000',
            'vehicle_plate' => $role === 'driver' ? 'B 1 AB' : null,
        ]);
    }

    /** Header Bearer untuk pengguna (token baru). */
    private function as(User $user): array
    {
        return ['Authorization' => 'Bearer '.ApiToken::issue($user, 'tes'), 'Accept' => 'application/json'];
    }

    public function test_login_memberi_token_dan_me_mengenali_pengguna(): void
    {
        $user = $this->user('passenger', ['email' => 'budi@tes.id']);

        $res = $this->postJson('/api/v1/login', ['email' => 'budi@tes.id', 'password' => 'password', 'device_name' => 'Pixel'])
            ->assertOk()->assertJsonPath('user.role', 'passenger')->assertJsonMissingPath('user.password');
        $token = $res->json('token');

        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])
            ->assertOk()->assertJsonPath('user.id', $user->id);

        // Token disimpan sebagai hash, bukan teks asli
        $this->assertDatabaseMissing('api_tokens', ['token_hash' => $token]);
        $this->assertDatabaseHas('api_tokens', ['token_hash' => hash('sha256', $token), 'name' => 'Pixel']);
    }

    public function test_login_salah_dan_tanpa_token_ditolak(): void
    {
        $this->user('passenger', ['email' => 'budi@tes.id']);

        $this->postJson('/api/v1/login', ['email' => 'budi@tes.id', 'password' => 'salah'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer palsu'])->assertUnauthorized();
    }

    public function test_daftar_driver_wajib_plat_dan_langsung_dapat_token(): void
    {
        $base = ['name' => 'Andi', 'email' => 'andi@tes.id', 'phone' => '081211112222', 'role' => 'driver',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'];

        $this->postJson('/api/v1/daftar', $base)->assertJsonValidationErrors('vehicle_plate');
        $this->postJson('/api/v1/daftar', $base + ['vehicle_plate' => 'bk 1 xy'])
            ->assertCreated()->assertJsonPath('user.vehicle_plate', 'BK 1 XY')->assertJsonStructure(['token']);
    }

    public function test_logout_hanya_menghapus_token_perangkat_ini(): void
    {
        $driver = $this->user('driver', ['is_online' => true]);
        $hpA = $this->as($driver);
        $hpB = $this->as($driver);

        $this->postJson('/api/v1/logout', [], $hpA)->assertOk();
        $this->assertFalse($driver->fresh()->is_online);
        $this->assertSame(1, $driver->apiTokens()->count());

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $hpA)->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $hpB)->assertOk();
    }

    public function test_alur_lengkap_lewat_api(): void
    {
        $passenger = $this->user('passenger');
        $driver = $this->user('driver', ['is_online' => true, 'lat' => -6.176, 'lng' => 106.828]);
        $p = $this->as($passenger);
        $d = $this->as($driver);

        $this->postJson('/api/v1/penumpang/estimasi', $this->coords, $p)->assertOk()->assertJsonPath('price', 14000);
        $rideId = $this->postJson('/api/v1/penumpang/pesan', $this->coords, $p)->assertCreated()->json('ride.id');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/driver/pesanan', $d)->assertOk()->assertJsonPath('nearby.0.id', $rideId);
        $this->postJson("/api/v1/driver/pesanan/{$rideId}/terima", [], $d)->assertOk();
        $this->postJson('/api/v1/driver/lokasi', ['lat' => -6.18, 'lng' => 106.83], $d)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/penumpang/pesanan-aktif', $p)->assertOk()
            ->assertJsonPath('ride.status', 'accepted')
            ->assertJsonPath('ride.driver.lat', -6.18);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/driver/lokasi', ['lat' => -6.1754, 'lng' => 106.8272], $d)->assertOk();
        $this->postJson("/api/v1/driver/pesanan/{$rideId}/jemput", [], $d)->assertOk();
        $this->postJson('/api/v1/driver/lokasi', ['lat' => -6.2088, 'lng' => 106.8456], $d)->assertOk();
        $this->postJson("/api/v1/driver/pesanan/{$rideId}/selesai", [], $d)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/penumpang/pesanan/{$rideId}/nilai", ['rating' => 5, 'review' => 'Mantap'], $p)
            ->assertOk()->assertJsonPath('ride.rating', 5);
        $this->getJson('/api/v1/riwayat', $p)->assertOk()
            ->assertJsonPath('summary.total_trips', 1)
            ->assertJsonPath('summary.total_money', 14000)
            ->assertJsonPath('rides.0.id', $rideId);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/riwayat', $d)->assertOk()->assertJsonPath('summary.rating.avg', 5);
        $this->getJson("/api/v1/pengguna/{$passenger->id}", $d)->assertOk()->assertJsonPath('profile.completed_trips', 1);
    }

    public function test_peran_dijaga_di_api(): void
    {
        $p = $this->as($this->user('passenger'));
        $this->getJson('/api/v1/driver/pesanan', $p)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $d = $this->as($this->user('driver'));
        $this->postJson('/api/v1/penumpang/pesan', $this->coords, $d)->assertForbidden();
    }

    public function test_ubah_profil_dan_password_lewat_api(): void
    {
        $driver = $this->user('driver');
        $hpIni = $this->as($driver);
        $hpLain = $this->as($driver);

        $this->getJson('/api/v1/profil', $hpIni)->assertOk()->assertJsonPath('profile.role', 'driver');
        $this->putJson('/api/v1/profil', ['name' => 'Andi Baru', 'phone' => '0812 3456 7890', 'vehicle_plate' => 'd 5 zz'], $hpIni)
            ->assertOk()->assertJsonPath('user.vehicle_plate', 'D 5 ZZ');

        $this->putJson('/api/v1/profil/password', ['current_password' => 'salah', 'password' => 'barubaru1', 'password_confirmation' => 'barubaru1'], $hpIni)
            ->assertJsonValidationErrors('current_password');
        $this->putJson('/api/v1/profil/password', ['current_password' => 'password', 'password' => 'barubaru1', 'password_confirmation' => 'barubaru1'], $hpIni)
            ->assertOk();

        // Perangkat lain dikeluarkan, perangkat ini tetap login
        $this->assertSame(1, $driver->apiTokens()->count());
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $hpLain)->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $hpIni)->assertOk();
    }

    public function test_beranda_penumpang_lewat_api(): void
    {
        $passenger = $this->user('passenger');
        $driver = $this->user('driver');
        Ride::create(['passenger_id' => $passenger->id, 'driver_id' => $driver->id,
            'pickup_lat' => -6.17, 'pickup_lng' => 106.82, 'dest_lat' => -6.2, 'dest_lng' => 106.84,
            'dest_address' => 'Bundaran HI', 'distance_km' => 4, 'price' => 12500,
            'status' => Ride::COMPLETED, 'completed_at' => now()]);

        $this->getJson('/api/v1/penumpang/beranda', $this->as($passenger))->assertOk()
            ->assertJsonPath('active_ride', null)
            ->assertJsonPath('to_rate.can_rate', true)
            ->assertJsonPath('recent_destinations.0.address', 'Bundaran HI')
            ->assertJsonPath('month.trips', 1)
            ->assertJsonPath('month.spent', 12500)
            ->assertJsonPath('fare.min_price', 10000);
    }

    public function test_beranda_driver_lewat_api(): void
    {
        $passenger = $this->user('passenger', ['name' => 'Lina']);
        $driver = $this->user('driver');
        Ride::create(['passenger_id' => $passenger->id, 'driver_id' => $driver->id,
            'pickup_lat' => -6.17, 'pickup_lng' => 106.82, 'dest_lat' => -6.2, 'dest_lng' => 106.84,
            'distance_km' => 4, 'price' => 15000, 'status' => Ride::COMPLETED, 'completed_at' => now()]);

        $this->getJson('/api/v1/driver/beranda', $this->as($driver))->assertOk()
            ->assertJsonPath('today.earnings', 15000)
            ->assertJsonPath('today.trips', 1)
            ->assertJsonPath('recent.0.passenger', 'Lina')
            ->assertJsonPath('user.status', 'active');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/driver/beranda', $this->as($passenger))->assertForbidden();
    }
}
