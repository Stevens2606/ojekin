<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Semua pesan validasi tampil dalam bahasa Indonesia. */
class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pesan_daftar_berbahasa_indonesia(): void
    {
        $this->post('/daftar', ['email' => 'bukan-email', 'role' => 'passenger', 'password' => 'abc', 'password_confirmation' => 'abd'])
            ->assertSessionHasErrors([
                'name' => 'Nama wajib diisi.',
                'email' => 'Email harus berupa alamat email yang benar.',
                'phone' => 'No. HP wajib diisi.',
                'password' => 'Konfirmasi password tidak cocok.',
            ]);
    }

    public function test_ringkasan_kesalahan_api_berbahasa_indonesia(): void
    {
        $this->postJson('/api/v1/login')->assertStatus(422)
            ->assertJsonPath('message', 'Email wajib diisi. (dan 1 kesalahan lagi)');
    }

    /** @return array<string, array{string}> */
    public static function translationFiles(): array
    {
        return ['validation' => ['validation'], 'auth' => ['auth'], 'pagination' => ['pagination'], 'passwords' => ['passwords']];
    }

    #[DataProvider('translationFiles')]
    public function test_semua_kunci_bawaan_laravel_diterjemahkan(string $file): void
    {
        $english = Arr::dot(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php"));
        $path = lang_path("id/{$file}.php");
        $this->assertFileExists($path);
        $indonesian = Arr::dot(require $path);

        foreach (Arr::except($english, ['attributes', 'custom.attribute-name.rule-name']) as $key => $text) {
            $this->assertArrayHasKey($key, $indonesian);
            $this->assertNotSame($text, $indonesian[$key], $key);

            // Isian seperti :max atau :values tidak boleh hilang dari terjemahan.
            preg_match_all('/:(?!attribute)[a-z]+/', $text, $placeholders);
            foreach ($placeholders[0] as $placeholder) {
                $this->assertStringContainsString($placeholder, $indonesian[$key], $key);
            }
        }
    }
}
