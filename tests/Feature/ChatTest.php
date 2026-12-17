<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private User $passenger;
    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->passenger = User::factory()->create(['role' => 'passenger', 'name' => 'Budi Penumpang']);
        $this->driver = User::factory()->create(['role' => 'driver', 'name' => 'Andi Driver', 'vehicle_plate' => 'B 1']);
    }

    private function ride(string $status = Ride::ACCEPTED, bool $withDriver = true): Ride
    {
        return Ride::create([
            'passenger_id' => $this->passenger->id, 'driver_id' => $withDriver ? $this->driver->id : null,
            'pickup_lat' => -6.17, 'pickup_lng' => 106.82, 'dest_lat' => -6.2, 'dest_lng' => 106.84,
            'distance_km' => 4, 'price' => 10000, 'status' => $status,
        ]);
    }

    public function test_penumpang_dan_driver_bisa_saling_chat(): void
    {
        $ride = $this->ride();

        $this->actingAs($this->passenger)->postJson("/pesanan/{$ride->id}/chat", ['body' => '  Saya pakai   jaket merah  '])
            ->assertCreated()->assertJsonPath('message.body', 'Saya pakai jaket merah')->assertJsonPath('message.mine', true);

        // Driver: 1 belum dibaca (peek tidak menandai)
        $this->actingAs($this->driver)->getJson("/pesanan/{$ride->id}/chat?peek=1")->assertJsonPath('unread', 1);
        $this->actingAs($this->driver)->getJson("/pesanan/{$ride->id}/chat?peek=1")->assertJsonPath('unread', 1);

        // Driver membuka chat -> pesan terbaca
        $res = $this->actingAs($this->driver)->getJson("/pesanan/{$ride->id}/chat")->assertOk()
            ->assertJsonPath('messages.0.mine', false)
            ->assertJsonPath('messages.0.sender', 'Budi Penumpang')
            ->assertJsonPath('other', 'Budi Penumpang')
            ->assertJsonPath('can_send', true);
        $this->actingAs($this->driver)->getJson("/pesanan/{$ride->id}/chat?peek=1")->assertJsonPath('unread', 0);

        // Penumpang melihat pesannya sudah dibaca (✓✓)
        $firstId = $res->json('messages.0.id');
        $this->actingAs($this->passenger)->getJson("/pesanan/{$ride->id}/chat")->assertJsonPath('read_up_to', $firstId);

        // Balasan driver + ambil hanya pesan baru
        $this->actingAs($this->driver)->postJson("/pesanan/{$ride->id}/chat", ['body' => 'Siap, 3 menit lagi'])->assertCreated();
        $this->actingAs($this->passenger)->getJson("/pesanan/{$ride->id}/chat?after_id={$firstId}")
            ->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.body', 'Siap, 3 menit lagi');
    }

    public function test_orang_lain_tidak_bisa_membaca_atau_mengirim(): void
    {
        $ride = $this->ride();
        $stranger = User::factory()->create(['role' => 'passenger']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->getJson("/pesanan/{$ride->id}/chat")->assertUnauthorized();
        $this->actingAs($stranger)->getJson("/pesanan/{$ride->id}/chat")->assertNotFound();
        $this->actingAs($stranger)->postJson("/pesanan/{$ride->id}/chat", ['body' => 'halo'])->assertNotFound();
        $this->actingAs($admin)->getJson("/pesanan/{$ride->id}/chat")->assertNotFound();
    }

    public function test_chat_hanya_terbuka_selama_perjalanan(): void
    {
        $searching = $this->ride(Ride::SEARCHING, false);
        $this->actingAs($this->passenger)->postJson("/pesanan/{$searching->id}/chat", ['body' => 'halo'])
            ->assertStatus(409)->assertJsonPath('message', 'Chat bisa dipakai setelah driver menerima pesanan.');

        $done = $this->ride(Ride::COMPLETED);
        $done->messages()->create(['sender_id' => $this->driver->id, 'body' => 'Terima kasih!']);
        $this->actingAs($this->passenger)->postJson("/pesanan/{$done->id}/chat", ['body' => 'Sama-sama'])->assertStatus(409);
        // Riwayat chat tetap bisa dibaca
        $this->actingAs($this->passenger)->getJson("/pesanan/{$done->id}/chat")
            ->assertJsonPath('can_send', false)->assertJsonPath('messages.0.body', 'Terima kasih!');
    }

    public function test_pesan_kosong_atau_terlalu_panjang_ditolak(): void
    {
        $ride = $this->ride();
        $this->actingAs($this->passenger)->postJson("/pesanan/{$ride->id}/chat", ['body' => '   '])->assertStatus(422);
        $this->actingAs($this->passenger)->postJson("/pesanan/{$ride->id}/chat", ['body' => str_repeat('a', 1001)])
            ->assertJsonValidationErrors('body');
    }

    public function test_chat_lewat_api_token(): void
    {
        $ride = $this->ride(Ride::PICKED_UP);
        $p = ['Authorization' => 'Bearer '.ApiToken::issue($this->passenger, 'hp'), 'Accept' => 'application/json'];

        $this->postJson("/api/v1/pesanan/{$ride->id}/chat", ['body' => 'Lewat jalan tikus ya'], $p)->assertCreated();
        $this->getJson("/api/v1/pesanan/{$ride->id}/chat", $p)->assertOk()->assertJsonPath('messages.0.mine', true);
    }
}
