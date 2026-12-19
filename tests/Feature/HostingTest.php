<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Pengaman untuk server publik: simulasi, akun demo, proxy, dan pemeriksaan sebelum rilis. */
class HostingTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, bool $demo = false): User
    {
        $user = User::factory()->create(['role' => $role, 'phone' => '081200000000', 'vehicle_plate' => $role === 'driver' ? 'B 1 AB' : null]);
        $user->forceFill(['is_demo' => $demo])->save();

        return $user;
    }

    /** Nilai config/ojekin.php untuk variabel lingkungan tertentu. */
    private function ojekinConfig(array $env): array
    {
        $keys = ['APP_ENV', 'OJEKIN_SIMULATION', 'OJEKIN_DEMO_ACCOUNTS'];
        $before = array_intersect_key($_SERVER, array_flip($keys));
        $beforeEnv = array_intersect_key($_ENV, array_flip($keys));
        foreach ($keys as $key) {
            unset($_SERVER[$key], $_ENV[$key]);
        }
        $_SERVER = $env + $_SERVER;
        try {
            return require config_path('ojekin.php');
        } finally {
            foreach ($keys as $key) {
                unset($_SERVER[$key]);
            }
            $_SERVER = $before + $_SERVER;
            $_ENV = $beforeEnv + $_ENV;
        }
    }

    public function test_di_production_simulasi_dan_akun_demo_mati_kalau_tidak_diatur(): void
    {
        $production = $this->ojekinConfig(['APP_ENV' => 'production']);
        $this->assertFalse($production['simulation']);
        $this->assertFalse($production['demo_accounts']);

        $local = $this->ojekinConfig(['APP_ENV' => 'local']);
        $this->assertTrue($local['simulation']);
        $this->assertTrue($local['demo_accounts']);

        $this->assertSame('demo', $this->ojekinConfig(['APP_ENV' => 'production', 'OJEKIN_SIMULATION' => 'demo'])['simulation']);
    }

    public function test_simulasi_terbatas_hanya_untuk_akun_demo(): void
    {
        config(['ojekin.simulation' => 'demo']);
        $demo = $this->user('driver', demo: true);
        $real = $this->user('driver');

        $this->actingAs($demo)->getJson('/driver/simulasi/pesanan-terdekat')->assertOk();
        $this->actingAs($demo)->postJson('/saldo/isi', ['amount' => 20000, 'method' => 'demo'])->assertOk();
        $this->actingAs($demo)->getJson('/saldo/data')->assertJsonPath('demo', true);

        $this->actingAs($real)->getJson('/driver/simulasi/pesanan-terdekat')->assertNotFound();
        $this->actingAs($real)->postJson('/saldo/isi', ['amount' => 20000, 'method' => 'demo'])->assertForbidden();
        $this->actingAs($real)->getJson('/saldo/data')->assertJsonPath('demo', false);
        $this->assertSame(0, (int) $real->fresh()->balance);
    }

    public function test_akun_demo_dan_akun_sungguhan_tidak_saling_mendapat_pesanan(): void
    {
        config(['ojekin.simulation' => 'demo']);
        $at = ['is_online' => true, 'lat' => -6.1754, 'lng' => 106.8272, 'location_updated_at' => now()];
        $demoDriver = $this->user('driver', demo: true);
        $realDriver = $this->user('driver');
        $demoDriver->update($at);
        $realDriver->update($at);
        $order = ['pickup_lat' => -6.1754, 'pickup_lng' => 106.8272, 'pickup_address' => 'Monas',
            'dest_lat' => -6.1951, 'dest_lng' => 106.8230, 'dest_address' => 'HI', 'payment_method' => 'cash'];

        foreach ([[true, $demoDriver, $realDriver], [false, $realDriver, $demoDriver]] as [$demo, $match, $other]) {
            $passenger = $this->user('passenger', demo: $demo);
            $this->actingAs($passenger)->postJson('/penumpang/pesan', $order)->assertSuccessful();
            $ride = $passenger->ridesAsPassenger()->sole();
            $this->assertSame($match->id, $ride->offered_driver_id);

            // Tetap terpisah setelah pesanan dibuka untuk semua
            $ride->update(['open_to_all' => true]);
            $this->actingAs($other)->getJson('/driver/pesanan')->assertJsonCount(0, 'nearby');
            $this->actingAs($other)->postJson("/driver/pesanan/{$ride->id}/terima")->assertStatus(409);
            if ($other->is_demo) {
                $this->actingAs($other)->getJson('/driver/simulasi/pesanan-terdekat')->assertJsonPath('ride', null);
            }
            $this->actingAs($match)->postJson("/driver/pesanan/{$ride->id}/terima")->assertOk();
        }
    }

    public function test_saklar_simulasi_hanya_tampil_kalau_diizinkan(): void
    {
        config(['ojekin.simulation' => 'demo']);

        $this->actingAs($this->user('driver', demo: true))->get('/driver/peta')->assertOk()->assertSee('id="sim-switch"', false);
        $this->actingAs($this->user('driver'))->get('/driver/peta')->assertOk()->assertDontSee('id="sim-switch"', false);
    }

    public function test_api_memberi_tahu_aplikasi_apakah_simulasi_boleh(): void
    {
        config(['ojekin.simulation' => 'demo']);
        $this->postJson('/api/v1/login', ['email' => $this->user('driver', demo: true)->email, 'password' => 'password'])
            ->assertJsonPath('user.simulation', true);
        $this->postJson('/api/v1/login', ['email' => $this->user('driver')->email, 'password' => 'password'])
            ->assertJsonPath('user.simulation', false);
    }

    public function test_akun_demo_tidak_bisa_diubah_pengunjung(): void
    {
        $demo = $this->user('passenger', demo: true);
        $profile = ['name' => 'Diganti', 'phone' => '081299999999'];
        $password = ['current_password' => 'password', 'password' => 'barubaru1', 'password_confirmation' => 'barubaru1'];

        $this->actingAs($demo)->from('/profil')->put('/profil', $profile)->assertRedirect('/profil')->assertSessionHas('error');
        $this->actingAs($demo)->from('/profil')->put('/profil/password', $password)->assertRedirect('/profil')->assertSessionHas('error');
        $this->actingAs($demo, 'api')->putJson('/api/v1/profil', $profile)->assertForbidden();
        $this->actingAs($demo, 'api')->putJson('/api/v1/profil/password', $password)->assertForbidden();

        $this->assertSame($demo->name, $demo->fresh()->name);
        $this->assertTrue(Hash::check('password', $demo->fresh()->password));
    }

    public function test_lupa_password_tidak_berlaku_untuk_akun_demo(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/lupa-password', ['email' => $this->user('passenger', demo: true)->email])->assertOk();
        Notification::assertNothingSent();

        $real = $this->user('passenger');
        $this->postJson('/api/v1/lupa-password', ['email' => $real->email])->assertOk();
        Notification::assertSentTo($real, ResetPassword::class);
    }

    public function test_panel_akun_demo_di_halaman_masuk_mengikuti_pengaturan(): void
    {
        config(['ojekin.demo_accounts' => true]);
        $this->get('/login')->assertSee('penumpang@demo.test');
        config(['ojekin.demo_accounts' => false]);
        $this->get('/login')->assertOk()->assertDontSee('penumpang@demo.test');
    }

    public function test_seeder_tidak_membuat_akun_berpassword_umum_di_production(): void
    {
        $this->app['env'] = 'production';
        (new DatabaseSeeder)->run();
        $this->assertSame(0, User::count());

        $this->app['env'] = 'local';
        (new DatabaseSeeder)->run();
        $this->assertSame(3, User::count());
    }

    public function test_perintah_akun_demo_membuat_dan_memblokir(): void
    {
        $this->artisan('ojekin:akun-demo')->assertSuccessful();
        $this->artisan('ojekin:akun-demo')->assertSuccessful();

        $this->assertSame(2, User::where('is_demo', true)->count());
        $this->assertSame(0, User::where('role', 'admin')->count());
        $this->post('/login', ['email' => 'driver@demo.test', 'password' => 'password'])->assertRedirect('/driver');
        $this->post('/logout');

        $this->artisan('ojekin:akun-demo --blokir')->assertSuccessful();
        $this->post('/login', ['email' => 'driver@demo.test', 'password' => 'password'])->assertSessionHasErrors('email');
    }

    public function test_akun_demo_tidak_mengambil_alih_akun_orang_lain(): void
    {
        $real = User::factory()->create(['email' => 'penumpang@demo.test', 'role' => 'passenger']);

        $this->artisan('ojekin:akun-demo')->assertFailed();
        $this->assertFalse((bool) $real->fresh()->is_demo);
    }

    public function test_perintah_buat_admin_memakai_password_acak(): void
    {
        $this->assertSame(0, Artisan::call('ojekin:buat-admin', ['email' => 'saya@tes.id']));
        preg_match('/Password: (\S{20})/', Artisan::output(), $m);

        $admin = User::where('email', 'saya@tes.id')->sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue(Hash::check($m[1], $admin->password));

        $this->artisan('ojekin:buat-admin', ['email' => 'saya@tes.id'])->assertFailed();
        $this->artisan('ojekin:buat-admin', ['email' => 'bukan-email'])->assertFailed();
    }

    public function test_header_proxy_hanya_dipercaya_dari_proxy_yang_diatur(): void
    {
        Route::get('/tes-ip', fn () => ['ip' => request()->ip(), 'secure' => request()->isSecure()]);
        $forwarded = ['HTTP_X_FORWARDED_FOR' => '9.9.9.9', 'HTTP_X_FORWARDED_PROTO' => 'https'];

        // Pengunjung langsung tidak bisa memalsukan alamatnya
        $this->call('GET', '/tes-ip', server: ['REMOTE_ADDR' => '203.0.113.5'] + $forwarded)
            ->assertExactJson(['ip' => '203.0.113.5', 'secure' => false]);
        // Tunnel di laptop
        $this->call('GET', '/tes-ip', server: ['REMOTE_ADDR' => '127.0.0.1'] + $forwarded)
            ->assertExactJson(['ip' => '9.9.9.9', 'secure' => true]);
        // Proxy hosting
        config(['trustedproxy.proxies' => '203.0.113.0/24']);
        $this->call('GET', '/tes-ip', server: ['REMOTE_ADDR' => '203.0.113.5'] + $forwarded)
            ->assertExactJson(['ip' => '9.9.9.9', 'secure' => true]);
    }

    public function test_scheduler_selesai_tiap_menit_tanpa_proses_yang_hidup_terus(): void
    {
        foreach ($this->app->make(Schedule::class)->events() as $event) {
            $this->assertFalse($event->isRepeatable(), $event->getSummaryForDisplay());
        }
    }

    private function productionReady(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.debug' => false, 'app.url' => 'https://ojekin.test', 'session.secure' => true, 'mail.default' => 'smtp',
            'ojekin.simulation' => 'demo', 'trustedproxy.proxies' => '127.0.0.1',
        ]);
        Cache::put('ojekin-scheduler', now()->timestamp);
    }

    public function test_cek_hosting_lulus_kalau_pengaturannya_aman(): void
    {
        $this->productionReady();
        $this->artisan('ojekin:akun-demo');
        $this->artisan('ojekin:cek-hosting')->assertSuccessful();
    }

    public function test_cek_hosting_menemukan_pengaturan_berbahaya(): void
    {
        $problems = [
            'APP_DEBUG' => ['app.debug' => true],
            'APP_URL' => ['app.url' => 'http://localhost:8000'],
            'OJEKIN_SIMULATION' => ['ojekin.simulation' => true],
            'SESSION_SECURE_COOKIE' => ['session.secure' => null],
        ];
        foreach ($problems as $name => $config) {
            $this->productionReady();
            config($config);
            $this->artisan('ojekin:cek-hosting')->expectsOutputToContain($name)->assertFailed();
        }

        $this->productionReady();
        User::factory()->create(['email' => 'admin@demo.test', 'role' => 'admin']); // password: "password"
        $this->artisan('ojekin:cek-hosting')->expectsOutputToContain('admin@demo.test')->assertFailed();
    }
}
