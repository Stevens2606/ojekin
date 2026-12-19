<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Payment\Midtrans;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class CheckHosting extends Command
{
    /** Diisi scheduler tiap menit (lihat routes/console.php). */
    public const HEARTBEAT = 'ojekin-scheduler';

    private const HEARTBEAT_MAX_SECONDS = 180;

    protected $signature = 'ojekin:cek-hosting';

    protected $description = 'Periksa apakah pengaturan server aman untuk dibuka ke publik';

    public function handle(): int
    {
        $failed = array_keys(array_filter($this->required(), fn (bool $ok) => ! $ok));
        $warnings = array_keys(array_filter($this->recommended(), fn (bool $ok) => ! $ok));

        foreach ($failed as $message) {
            $this->error('HARUS DIPERBAIKI: '.$message);
        }
        foreach ($warnings as $message) {
            $this->warn('Perhatikan: '.$message);
        }
        if ($failed !== []) {
            return self::FAILURE;
        }
        $this->info('Semua syarat wajib terpenuhi.');

        return self::SUCCESS;
    }

    /** @return array<string, bool> pesan => lulus */
    private function required(): array
    {
        $weak = $this->accountsWithPublicPassword();

        return [
            'APP_ENV harus production.' => app()->isProduction(),
            'APP_DEBUG harus false (halaman error membocorkan isi server).' => ! config('app.debug'),
            'APP_KEY kosong, jalankan php artisan key:generate.' => filled(config('app.key')),
            'APP_URL harus alamat https yang bisa dibuka pengguna.' => str_starts_with((string) config('app.url'), 'https://'),
            'SESSION_SECURE_COOKIE harus true.' => (bool) config('session.secure'),
            'OJEKIN_SIMULATION harus false atau demo (siapa pun bisa mengisi saldo demo).' => config('ojekin.simulation') === 'demo'
                || ! filter_var(config('ojekin.simulation'), FILTER_VALIDATE_BOOLEAN),
            'Password umum "'.DemoAccounts::PASSWORD.'" masih dipakai: '.implode(', ', $weak) => $weak === [],
        ];
    }

    /** @return array<string, bool> pesan => lulus */
    private function recommended(): array
    {
        $lastRun = Cache::get(self::HEARTBEAT);

        return [
            'scheduler belum berjalan dalam 3 menit terakhir, cek cron-nya.' => $lastRun !== null
                && now()->timestamp - $lastRun <= self::HEARTBEAT_MAX_SECONDS,
            'MAIL_MAILER=log, jadi email lupa password tidak terkirim.' => config('mail.default') !== 'log',
            'TRUSTED_PROXIES=* hanya aman kalau server tidak bisa diakses tanpa proxy.' => config('trustedproxy.proxies') !== '*',
            'Midtrans memakai mode production: pembayaran memakai uang sungguhan.' => ! Midtrans::production(),
        ];
    }

    /** Akun contoh & admin yang masih memakai password dari README. @return list<string> */
    private function accountsWithPublicPassword(): array
    {
        return User::where('is_demo', false)
            ->where(fn ($q) => $q->where('role', User::ROLE_ADMIN)->orWhere('email', 'like', '%@demo.test'))
            ->get()
            ->filter(fn (User $u) => Hash::check(DemoAccounts::PASSWORD, $u->password))
            ->pluck('email')->values()->all();
    }
}
