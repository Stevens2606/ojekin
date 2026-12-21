<?php

namespace App\Http\Controllers;

use App\Support\SecretToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Pengganti terminal untuk hosting tanpa SSH: migrasi, akun demo, admin, cache, dan pemeriksaan.
 * Hanya perintah di daftar ini yang bisa dijalankan. Tertutup (404) selama OJEKIN_SETUP_TOKEN kosong.
 */
class SetupController extends Controller
{
    /** aksi => [label, perintah artisan, argumen tetap] */
    private const ACTIONS = [
        'status-migrasi' => ['Status migrasi', 'migrate:status', []],
        'migrate' => ['Migrasi database', 'migrate', ['--force' => true]],
        'buat-admin' => ['Buat admin (password acak, tampil sekali)', 'ojekin:buat-admin', []],
        'akun-demo' => ['Buat / pulihkan akun demo', 'ojekin:akun-demo', []],
        'blokir-demo' => ['Blokir akun demo', 'ojekin:akun-demo', ['--blokir' => true]],
        'optimize' => ['Simpan cache config & rute (setelah .env diubah)', 'optimize', []],
        'optimize-clear' => ['Hapus cache config & rute', 'optimize:clear', []],
        'cek-hosting' => ['Cek kesiapan hosting', 'ojekin:cek-hosting', []],
    ];

    public function show(string $token): Response
    {
        SecretToken::abortUnlessMatches('ojekin.setup_token', $token);

        return $this->page($token);
    }

    public function run(Request $request, string $token): Response
    {
        SecretToken::abortUnlessMatches('ojekin.setup_token', $token);
        // Tanpa sesi, jadi kesalahan ditampilkan langsung, bukan lewat redirect.
        $validator = Validator::make($request->only('aksi', 'email'), [
            'aksi' => ['required', 'string', Rule::in(array_keys(self::ACTIONS))],
            'email' => ['exclude_unless:aksi,buat-admin', 'required', 'email', 'max:150'],
        ]);
        if ($validator->fails()) {
            return $this->page($token, error: $validator->errors()->first(), status: 422);
        }
        $data = $validator->validated();

        [$label, $command, $arguments] = self::ACTIONS[$data['aksi']];
        if ($data['aksi'] === 'buat-admin') {
            $arguments = ['email' => $data['email']];
        }
        Log::warning('Halaman pasang menjalankan '.$command, ['ip' => $request->ip()]);

        try {
            $ok = Artisan::call($command, $arguments) === 0;
            $output = trim(Artisan::output());
        } catch (Throwable $e) {
            // Mis. kredensial database salah: tampilkan pesannya, karena tidak ada terminal untuk melihat log.
            report($e);
            [$ok, $output] = [false, class_basename($e).': '.$e->getMessage()];
        }

        return $this->page($token, ['label' => $label, 'ok' => $ok, 'output' => $output]);
    }

    /** @param array{label: string, ok: bool, output: string}|null $result */
    private function page(string $token, ?array $result = null, ?string $error = null, int $status = 200): Response
    {
        $actions = array_map(fn (array $action) => $action[0], self::ACTIONS);

        // Password admin bisa tampil di halaman ini: jangan disimpan browser atau proxy.
        return response()->view('setup', compact('token', 'actions', 'result', 'error'), $status)
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex');
    }
}
