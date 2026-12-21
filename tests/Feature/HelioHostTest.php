<?php

namespace Tests\Feature;

use App\Console\Commands\CheckHosting;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Hosting tanpa SSH (HelioHost/Plesk): cron lewat URL dan halaman pemasangan tanpa terminal. */
class HelioHostTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-rahasia-yang-panjangnya-lebih-dari-32-karakter';

    public function test_semua_tugas_terjadwal_berjalan_di_proses_yang_sama_tanpa_proc_open(): void
    {
        $events = $this->app->make(Schedule::class)->events();

        $this->assertNotEmpty($events);
        foreach ($events as $event) {
            $this->assertInstanceOf(CallbackEvent::class, $event, $event->getSummaryForDisplay());
        }
    }

    public function test_url_cron_menjalankan_scheduler(): void
    {
        config(['ojekin.cron_token' => self::TOKEN]);
        $passenger = User::factory()->create(['role' => 'passenger']);
        $ride = Ride::create([
            'passenger_id' => $passenger->id,
            'pickup_lat' => -6.1754, 'pickup_lng' => 106.8272, 'dest_lat' => -6.2, 'dest_lng' => 106.84,
            'distance_km' => 3, 'price' => 10000, 'status' => Ride::SEARCHING,
        ]);
        DB::table('rides')->where('id', $ride->id)->update(['created_at' => now()->subHour()]);

        $this->get('/api/cron/'.self::TOKEN)->assertOk()->assertSee('ok');

        $this->assertSame(Ride::CANCELLED, $ride->fresh()->status);
        $this->assertNotNull(Cache::get(CheckHosting::HEARTBEAT));
        $this->assertDatabaseCount('sessions', 0);
    }

    public function test_url_cron_tertutup_tanpa_token_yang_benar(): void
    {
        $this->get('/api/cron/'.self::TOKEN)->assertNotFound();

        config(['ojekin.cron_token' => 'pendek']);
        $this->get('/api/cron/pendek')->assertNotFound();

        config(['ojekin.cron_token' => self::TOKEN]);
        $this->get('/api/cron/salah-'.self::TOKEN)->assertNotFound();
        $this->assertNull(Cache::get(CheckHosting::HEARTBEAT));
    }

    public function test_halaman_pasang_tertutup_tanpa_token(): void
    {
        $this->get('/pasang/'.self::TOKEN)->assertNotFound();
        $this->post('/pasang/'.self::TOKEN, ['aksi' => 'migrate'])->assertNotFound();

        config(['ojekin.setup_token' => self::TOKEN]);
        $this->get('/pasang/salah')->assertNotFound();
        $this->get('/pasang/'.self::TOKEN)->assertOk()->assertSee('Migrasi database');
    }

    public function test_halaman_pasang_menjalankan_perintah_yang_diizinkan(): void
    {
        config(['ojekin.setup_token' => self::TOKEN]);
        $url = '/pasang/'.self::TOKEN;

        $this->post($url, ['aksi' => 'migrate'])->assertOk()->assertSee('Selesai');
        $this->post($url, ['aksi' => 'akun-demo'])->assertOk()->assertSee('Akun demo siap');
        $this->assertSame(2, User::where('is_demo', true)->count());

        $this->post($url, ['aksi' => 'buat-admin', 'email' => 'saya@tes.id'])->assertOk()->assertSee('Password:');
        $this->assertTrue(User::where('email', 'saya@tes.id')->sole()->isAdmin());

        $this->post($url, ['aksi' => 'buat-admin', 'email' => 'bukan-email'])->assertUnprocessable();
        $this->post($url, ['aksi' => 'db:wipe'])->assertUnprocessable();
        $this->assertSame(3, User::count());
    }

    public function test_halaman_pasang_bisa_dibuka_sebelum_tabel_sesi_dan_cache_ada(): void
    {
        config(['ojekin.setup_token' => self::TOKEN]);
        Schema::drop('sessions');
        Schema::drop('cache');

        $this->get('/pasang/'.self::TOKEN)->assertOk();
        $this->post('/pasang/'.self::TOKEN, ['aksi' => 'status-migrasi'])->assertOk()->assertSee('Selesai');
    }

    public function test_kesalahan_perintah_ditampilkan_di_halaman(): void
    {
        config(['ojekin.setup_token' => self::TOKEN]);
        Artisan::shouldReceive('call')->andThrow(new \RuntimeException('Access denied for user'));

        $this->post('/pasang/'.self::TOKEN, ['aksi' => 'migrate'])->assertOk()
            ->assertSee('Gagal')->assertSee('Access denied for user');
    }

    public function test_keluaran_perintah_ditampilkan_aman(): void
    {
        config(['ojekin.setup_token' => self::TOKEN]);

        $this->post('/pasang/'.self::TOKEN, ['aksi' => 'buat-admin', 'email' => '"<script>"@tes.id'])
            ->assertDontSee('<script>', false);
        $this->post('/pasang/'.self::TOKEN, ['aksi' => '<script>'])->assertDontSee('<script>', false);
    }

    public function test_cek_hosting_mengikuti_jarak_cron_dan_mengingatkan_token_pasang(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.debug' => false, 'app.url' => 'https://ojekin.test', 'session.secure' => true, 'mail.default' => 'smtp',
            'ojekin.simulation' => 'demo', 'trustedproxy.proxies' => '127.0.0.1', 'ojekin.cron_minutes' => 5,
        ]);
        Cache::put(CheckHosting::HEARTBEAT, now()->subMinutes(6)->timestamp);
        $this->artisan('ojekin:cek-hosting')->doesntExpectOutputToContain('scheduler')->assertSuccessful();

        Cache::put(CheckHosting::HEARTBEAT, now()->subMinutes(10)->timestamp);
        config(['ojekin.setup_token' => self::TOKEN]);
        $this->artisan('ojekin:cek-hosting')
            ->expectsOutputToContain('scheduler')
            ->expectsOutputToContain('OJEKIN_SETUP_TOKEN')
            ->assertSuccessful();
    }
}
