<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const SENT = 'Kalau email itu terdaftar, tautan untuk mengganti password sudah dikirim. Cek juga folder spam.';

    private const INVALID = 'Tautan ganti password tidak berlaku atau sudah kedaluwarsa. Minta tautan baru.';

    private function user(string $email = 'budi@tes.id'): User
    {
        return User::factory()->create(['email' => $email, 'role' => 'passenger', 'phone' => '081200000000']);
    }

    private function payload(User $user, array $changes = []): array
    {
        return $changes + [
            // Token baru membatalkan yang lama, jadi hanya dibuat kalau tidak diberikan.
            'token' => $changes['token'] ?? Password::createToken($user),
            'email' => $user->email,
            'password' => 'barubaru1',
            'password_confirmation' => 'barubaru1',
        ];
    }

    public function test_lupa_password_lewat_web_mengirim_tautan_yang_bisa_dipakai(): void
    {
        Notification::fake();
        $user = $this->user();

        $this->get('/login')->assertSee(route('password.request'));
        $this->get('/lupa-password')->assertOk();
        $this->from('/lupa-password')->post('/lupa-password', ['email' => $user->email])
            ->assertRedirect('/lupa-password')->assertSessionHas('success', self::SENT);

        $sent = Notification::sent($user, ResetPassword::class)->sole();
        $mail = $sent->toMail($user);
        $this->assertSame('Ganti password Ojekin', $mail->subject);
        $this->get($mail->actionUrl)->assertOk()->assertSee($user->email)->assertSee($sent->token);
        $this->post('/ganti-password', $this->payload($user, ['token' => $sent->token]))
            ->assertRedirect('/login')->assertSessionHas('success');

        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'barubaru1'])->assertRedirect($user->homeRoute());
    }

    public function test_lupa_password_lewat_api(): void
    {
        Notification::fake();
        $user = $this->user();

        $this->postJson('/api/v1/lupa-password', ['email' => $user->email])
            ->assertOk()->assertExactJson(['message' => self::SENT]);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);

        $this->postJson('/api/v1/ganti-password', $this->payload($user))
            ->assertOk()->assertJsonMissingPath('token');
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'barubaru1'])->assertOk();
    }

    public function test_jawaban_tidak_membocorkan_email_yang_terdaftar(): void
    {
        Notification::fake();
        $user = $this->user();

        // Terdaftar, terdaftar tetapi baru saja meminta, dan tidak terdaftar: jawabannya sama.
        foreach ([$user->email, $user->email, 'tidakada@tes.id'] as $email) {
            $this->postJson('/api/v1/lupa-password', ['email' => $email])
                ->assertOk()->assertExactJson(['message' => self::SENT]);
        }
        Notification::assertCount(1);

        foreach ([$user->email, 'tidakada@tes.id'] as $email) {
            $this->postJson('/api/v1/ganti-password', $this->payload($user, ['token' => 'salah', 'email' => $email]))
                ->assertUnprocessable()->assertJsonPath('errors.email.0', self::INVALID);
        }
    }

    public function test_gagal_kirim_email_tidak_membocorkan_apa_pun(): void
    {
        config(['mail.default' => 'tidak-ada']);

        $this->postJson('/api/v1/lupa-password', ['email' => $this->user()->email])
            ->assertOk()->assertExactJson(['message' => self::SENT]);
    }

    public function test_tautan_memakai_alamat_aplikasi_bukan_header_permintaan(): void
    {
        Notification::fake();
        config(['app.url' => 'https://ojekin.test']);
        $user = $this->user();

        $this->postJson('/api/v1/lupa-password', ['email' => $user->email], ['X-Forwarded-Host' => 'jahat.test'])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class,
            fn (ResetPassword $n) => str_starts_with($n->toMail($user)->actionUrl, 'https://ojekin.test/ganti-password/'));
    }

    public function test_isi_email_berbahasa_indonesia(): void
    {
        $user = $this->user();
        $html = (string) (new ResetPassword('abc'))->toMail($user)->render();

        $this->assertStringContainsString('60 menit', $html);
        foreach (['Regards', 'having trouble', 'All rights reserved', 'Hello!'] as $english) {
            $this->assertStringNotContainsString($english, $html);
        }
    }

    public function test_tautan_hanya_sekali_pakai_dan_kedaluwarsa(): void
    {
        $user = $this->user();
        $used = $this->payload($user);
        $this->postJson('/api/v1/ganti-password', $used)->assertOk();
        $this->postJson('/api/v1/ganti-password', ['password' => 'lainlain1', 'password_confirmation' => 'lainlain1'] + $used)
            ->assertJsonValidationErrors('email');

        $expired = $this->payload($user, ['password' => 'lainlain1', 'password_confirmation' => 'lainlain1']);
        $this->travel(61)->minutes();
        $this->post('/ganti-password', $expired)->assertSessionHasErrors(['email' => self::INVALID]);

        $this->assertTrue(Hash::check('barubaru1', $user->fresh()->password));
    }

    public function test_password_baru_divalidasi_dan_tautan_tetap_berlaku(): void
    {
        $user = $this->user();
        $data = $this->payload($user);

        $this->postJson('/api/v1/ganti-password', ['password' => 'pendek', 'password_confirmation' => 'pendek'] + $data)
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/ganti-password', ['password_confirmation' => 'berbeda1'] + $data)
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/ganti-password', $data)->assertOk();
    }

    public function test_ganti_password_mengeluarkan_semua_perangkat(): void
    {
        $user = $this->user();
        $other = $this->user('lain@tes.id');
        $user->forceFill(['remember_token' => 'lama'])->save();
        $phone = ApiToken::issue($user, 'HP');
        ApiToken::issue($other, 'HP lain');

        // Browser lain yang masih masuk
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/profil')->assertOk();

        $this->postJson('/api/v1/ganti-password', $this->payload($user))->assertOk();

        $this->assertNotSame('lama', $user->fresh()->remember_token);
        $this->assertSame(1, $other->apiTokens()->count());
        Auth::forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$phone}"])->assertUnauthorized();
        Auth::forgetGuards();
        $this->get('/profil')->assertRedirect('/login');
    }

    public function test_tautan_tetap_bisa_dipakai_saat_masih_masuk_di_browser(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $data = $this->payload($user);

        $this->get("/ganti-password/{$data['token']}?email={$user->email}")->assertOk()->assertSee('Buat password baru');
        $this->post('/ganti-password', $data)->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/login')->assertOk()->assertSee('Password berhasil diganti');
    }

    public function test_permintaan_dibatasi_tanpa_mengganggu_login(): void
    {
        $user = $this->user();
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/lupa-password', ['email' => "x{$i}@tes.id"])->assertOk();
        }
        $this->postJson('/api/v1/lupa-password', ['email' => 'x6@tes.id'])->assertTooManyRequests();
        foreach (range(1, 6) as $i) {
            $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        }
    }
}
