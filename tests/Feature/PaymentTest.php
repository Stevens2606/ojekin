<?php

namespace Tests\Feature;

use App\Models\Ride;
use App\Models\Topup;
use App\Models\User;
use App\Services\Payment\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentTest extends TestCase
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
        config(['services.midtrans.server_key' => null, 'ojekin.simulation' => true]);
        $this->passenger = User::factory()->create(['role' => 'passenger']);
        $this->driver = User::factory()->create(['role' => 'driver', 'vehicle_plate' => 'B 1', 'is_online' => true, 'lat' => -6.176, 'lng' => 106.8272]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function order(string $method = 'wallet')
    {
        return $this->actingAs($this->passenger)->postJson('/penumpang/pesan', $this->coords + ['payment_method' => $method]);
    }

    private function finish(int $id): void
    {
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$id}/terima")->assertOk();
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$id}/jemput")->assertOk();
        $this->driver->update(['lat' => $this->coords['dest_lat'], 'lng' => $this->coords['dest_lng']]);
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$id}/selesai")->assertOk();
        $this->driver->update(['lat' => $this->coords['pickup_lat'], 'lng' => $this->coords['pickup_lng']]);
    }

    public function test_isi_saldo_demo(): void
    {
        $this->actingAs($this->passenger)->postJson('/saldo/isi', ['amount' => 50000, 'method' => 'demo'])
            ->assertOk()->assertJsonPath('balance', 50000)->assertJsonPath('transactions.0.type', 'topup');
        $this->assertSame(50000, $this->passenger->fresh()->balance);

        $this->actingAs($this->passenger)->postJson('/saldo/isi', ['amount' => 5000, 'method' => 'demo'])->assertJsonValidationErrors('amount');
        config(['ojekin.simulation' => false]);
        $this->actingAs($this->passenger)->postJson('/saldo/isi', ['amount' => 50000, 'method' => 'demo'])->assertForbidden();
    }

    public function test_ojekinpay_ditolak_kalau_saldo_kurang(): void
    {
        $this->order('wallet')->assertStatus(422)->assertJsonPath('message', 'Saldo OjekinPay tidak cukup. Isi saldo dulu atau pilih Tunai.');
        $this->assertSame(0, Ride::count());

        $q = $this->actingAs($this->passenger)->postJson('/penumpang/estimasi', $this->coords)->json();
        $this->assertFalse($q['wallet_enough']);
        $this->assertSame(0, $q['balance']);
    }

    public function test_ojekinpay_dipotong_saat_pesan_dan_driver_dapat_tarif_dikurangi_komisi(): void
    {
        Wallet::post($this->passenger->id, 100000, 'topup', 'tes');
        $ride = $this->order('wallet')->assertCreated()->assertJsonPath('ride.payment_method', 'wallet')->json('ride');
        $price = $ride['price'];
        $this->assertSame(100000 - $price, $this->passenger->fresh()->balance);

        $this->finish($ride['id']);
        $commission = (int) (round($price * 0.10 / 100) * 100);
        $r = Ride::find($ride['id']);
        $this->assertSame($commission, $r->commission);
        $this->assertSame($price - $commission, $r->driver_earning);
        $this->assertSame($price - $commission, $this->driver->fresh()->balance);
        $this->assertSame(100000 - $price, $this->passenger->fresh()->balance);
    }

    public function test_tunai_komisi_dipotong_dari_saldo_driver(): void
    {
        $ride = $this->order('cash')->assertCreated()->json('ride');
        $this->finish($ride['id']);
        $commission = (int) (round($ride['price'] * 0.10 / 100) * 100);
        $this->assertSame(-$commission, $this->driver->fresh()->balance);
        $this->assertSame(0, $this->passenger->fresh()->balance);

        $this->actingAs($this->driver)->getJson('/saldo/data')
            ->assertJsonPath('transactions.0.type', 'commission')
            ->assertJsonPath('driver.today_trips', 1);
    }

    public function test_batal_gratis_saldo_kembali_penuh(): void
    {
        Wallet::post($this->passenger->id, 100000, 'topup', 'tes');
        $id = $this->order('wallet')->json('ride.id');
        $this->actingAs($this->passenger)->postJson("/penumpang/pesanan/{$id}/batal", ['reason' => 'change_plan'])->assertOk()->assertJsonPath('fee', 0);
        $this->assertSame(100000, $this->passenger->fresh()->balance);
        $this->assertSame(0, $this->passenger->fresh()->cancel_fee_due);
    }

    public function test_batal_berbayar_dengan_ojekinpay_dipotong_langsung(): void
    {
        Wallet::post($this->passenger->id, 100000, 'topup', 'tes');
        $id = $this->order('wallet')->json('ride.id');
        $this->actingAs($this->driver)->postJson("/driver/pesanan/{$id}/terima")->assertOk();
        Carbon::setTestNow(now()->addMinutes(3));
        $this->actingAs($this->passenger)->postJson("/penumpang/pesanan/{$id}/batal", ['reason' => 'change_plan'])->assertJsonPath('fee', 5000);

        $this->assertSame(95000, $this->passenger->fresh()->balance);
        $this->assertSame(0, $this->passenger->fresh()->cancel_fee_due, 'tidak ditagih lagi di pesanan berikutnya');
    }

    public function test_biaya_batal_lama_tidak_hilang_kalau_pesanan_berikutnya_dibatalkan(): void
    {
        $this->passenger->forceFill(['cancel_fee_due' => 5000])->save();
        $id = $this->order('cash')->json('ride.id');
        $this->assertSame(0, $this->passenger->fresh()->cancel_fee_due);
        $this->actingAs($this->passenger)->postJson("/penumpang/pesanan/{$id}/batal", ['reason' => 'change_plan'])->assertOk();
        $this->assertSame(5000, $this->passenger->fresh()->cancel_fee_due);
    }

    public function test_tunai_dengan_biaya_batal_lama_ikut_disetor_driver(): void
    {
        $this->passenger->forceFill(['cancel_fee_due' => 5000])->save();
        $ride = $this->order('cash')->json('ride');
        $this->finish($ride['id']);
        $fare = $ride['price'] - 5000;
        $commission = (int) (round($fare * 0.10 / 100) * 100);
        $this->assertSame(-($commission + 5000), $this->driver->fresh()->balance);
        $this->assertSame($fare - $commission, Ride::find($ride['id'])->driver_earning);
    }

    public function test_admin_batal_saldo_dikembalikan(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Wallet::post($this->passenger->id, 100000, 'topup', 'tes');
        $id = $this->order('wallet')->json('ride.id');
        $this->actingAs($admin)->post("/admin/pesanan/{$id}/batal", ['reason' => 'tes'])->assertRedirect();
        $this->assertSame(100000, $this->passenger->fresh()->balance);
    }

    public function test_midtrans_snap_lalu_cek_status(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-xxx', 'services.midtrans.client_key' => 'SB-Mid-client-xxx']);
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['token' => 'tok123', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/tok123'], 201),
            'api.sandbox.midtrans.com/v2/*' => Http::sequence()
                ->push(['transaction_status' => 'pending', 'gross_amount' => '50000.00', 'payment_type' => 'qris'])
                ->push(['transaction_status' => 'settlement', 'gross_amount' => '50000.00', 'payment_type' => 'qris']),
        ]);

        $res = $this->actingAs($this->passenger)->postJson('/saldo/isi', ['amount' => 50000, 'method' => 'midtrans'])
            ->assertCreated()->assertJsonPath('topup.snap_token', 'tok123')->assertJsonPath('balance', 0);
        $id = $res->json('topup.id');

        Http::assertSent(fn ($r) => str_contains($r->url(), 'snap/v1/transactions')
            && $r['transaction_details']['gross_amount'] === 50000
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('SB-Mid-server-xxx:')));

        $this->actingAs($this->passenger)->postJson("/saldo/isi/{$id}/cek")->assertJsonPath('topup.status', 'pending')->assertJsonPath('balance', 0);
        $this->actingAs($this->passenger)->postJson("/saldo/isi/{$id}/cek")->assertJsonPath('topup.status', 'paid')->assertJsonPath('balance', 50000);
        // Dicek lagi tidak menambah saldo dua kali
        $this->actingAs($this->passenger)->postJson("/saldo/isi/{$id}/cek")->assertJsonPath('balance', 50000);

        $other = User::factory()->create(['role' => 'passenger']);
        $this->actingAs($other)->postJson("/saldo/isi/{$id}/cek")->assertNotFound();
    }

    public function test_notifikasi_midtrans_dengan_tanda_tangan(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-xxx']);
        $topup = Topup::create(['user_id' => $this->passenger->id, 'order_id' => 'OJK-1', 'amount' => 20000, 'method' => 'midtrans', 'status' => 'pending']);
        $payload = ['order_id' => 'OJK-1', 'status_code' => '200', 'gross_amount' => '20000.00', 'transaction_status' => 'settlement', 'payment_type' => 'gopay'];

        $this->postJson('/midtrans/notifikasi', $payload + ['signature_key' => 'palsu'])->assertForbidden();
        $this->assertSame(0, $this->passenger->fresh()->balance);

        $sig = hash('sha512', 'OJK-1'.'200'.'20000.00'.'SB-Mid-server-xxx');
        $this->postJson('/midtrans/notifikasi', $payload + ['signature_key' => $sig])->assertOk();
        $this->postJson('/midtrans/notifikasi', $payload + ['signature_key' => $sig])->assertOk();
        $this->assertSame(20000, $this->passenger->fresh()->balance);
        $this->assertSame('paid', $topup->fresh()->status);

        // Jumlah tidak cocok -> diabaikan
        $t2 = Topup::create(['user_id' => $this->passenger->id, 'order_id' => 'OJK-2', 'amount' => 20000, 'method' => 'midtrans', 'status' => 'pending']);
        $p2 = ['order_id' => 'OJK-2', 'status_code' => '200', 'gross_amount' => '1000.00', 'transaction_status' => 'settlement'];
        $this->postJson('/midtrans/notifikasi', $p2 + ['signature_key' => hash('sha512', 'OJK-2'.'200'.'1000.00'.'SB-Mid-server-xxx')])->assertOk();
        $this->assertSame('pending', $t2->fresh()->status);
    }

    public function test_tanpa_midtrans_key_pesan_jelas(): void
    {
        $this->actingAs($this->passenger)->postJson('/saldo/isi', ['amount' => 50000, 'method' => 'midtrans'])
            ->assertStatus(503)->assertJsonPath('message', 'Midtrans belum diatur. Isi MIDTRANS_SERVER_KEY dan MIDTRANS_CLIENT_KEY di .env.');
    }

    public function test_api_saldo(): void
    {
        $token = \App\Models\ApiToken::issue($this->passenger, 'tes');
        $this->withToken($token)->getJson('/api/v1/saldo')->assertOk()->assertJsonPath('balance', 0)->assertJsonPath('demo', true);
        $this->withToken($token)->postJson('/api/v1/saldo/isi', ['amount' => 20000, 'method' => 'demo'])->assertOk()->assertJsonPath('balance', 20000);
        $this->withToken($token)->getJson('/api/v1/me')->assertJsonPath('user.balance', 20000);
    }

    public function test_halaman_saldo_beranda_dan_admin_tampil(): void
    {
        Wallet::post($this->passenger->id, 50000, 'topup', 'tes');
        $this->actingAs($this->passenger)->get('/saldo')->assertOk()->assertSee('Saldo OjekinPay')->assertSee('Rp 50.000');
        $this->actingAs($this->passenger)->get('/penumpang')->assertOk()->assertSee('Rp 50.000');
        $ride = $this->order('cash')->json('ride');
        $this->finish($ride['id']);
        $this->actingAs($this->driver)->get('/saldo')->assertOk()->assertSee('Komisi hari ini')->assertSee('komisi pesanan tunai belum disetor');
        $this->actingAs($this->driver)->get('/driver')->assertOk()->assertSee('Pendapatan bersih');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('komisi');
        $this->actingAs($admin)->get("/admin/pesanan/{$ride['id']}")->assertOk()->assertSee('Komisi aplikasi');
        $this->actingAs($admin)->get("/admin/pengguna/{$this->driver->id}")->assertOk()->assertSee('Saldo OjekinPay');
    }

    public function test_driver_dengan_minus_melewati_batas_tidak_bisa_menerima_pesanan_tunai(): void
    {
        Wallet::post($this->driver->id, -50000, 'commission', 'Komisi');
        $tunai = $this->order('cash')->json('ride.id');

        // Tepat di batas masih boleh, lewat sedikit ditolak.
        Wallet::post($this->driver->id, -100, 'commission', 'Komisi');
        $this->actingAs($this->driver->fresh())->postJson("/driver/pesanan/{$tunai}/terima")->assertStatus(422)
            ->assertJsonPath('message', 'Saldomu minus Rp 50.100, melewati batas Rp 50.000. Isi saldo dulu untuk menerima pesanan tunai.');
        $this->assertNull(Ride::find($tunai)->driver_id);

        Wallet::post($this->driver->id, 100, 'topup', 'Isi saldo');
        $this->actingAs($this->driver->fresh())->postJson("/driver/pesanan/{$tunai}/terima")->assertOk();
    }

    public function test_driver_dengan_minus_besar_tetap_bisa_menerima_pesanan_ojekinpay(): void
    {
        Wallet::post($this->driver->id, -5000000, 'commission', 'Komisi');
        Wallet::post($this->passenger->id, 100000, 'topup', 'Isi saldo');
        $id = $this->order('wallet')->json('ride.id');

        $this->actingAs($this->driver->fresh())->postJson("/driver/pesanan/{$id}/terima")->assertOk();
    }

    public function test_halaman_saldo_memberi_tahu_batas_minus(): void
    {
        Wallet::post($this->driver->id, -1000, 'commission', 'Komisi');

        $this->actingAs($this->driver->fresh())->get('/saldo')->assertOk()->assertSee('lebih dari Rp 50.000');
    }
}
