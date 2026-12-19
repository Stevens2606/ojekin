<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    private const PASSWORD_LENGTH = 20;

    protected $signature = 'ojekin:buat-admin {email} {--nama=Admin Ojekin}';

    protected $description = 'Buat akun admin dengan password acak (ditampilkan sekali)';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        if (Validator::make(['email' => $email], ['email' => ['email', 'max:150']])->fails()) {
            $this->error('Format email salah.');

            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('Email itu sudah dipakai. Kalau lupa passwordnya, pakai halaman Lupa password.');

            return self::FAILURE;
        }

        $password = Str::random(self::PASSWORD_LENGTH);
        User::create([
            'name' => $this->option('nama'),
            'email' => $email,
            'password' => $password,
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_ACTIVE,
        ]);
        $this->info("Admin {$email} dibuat.");
        $this->line("Password: {$password}");
        $this->line('Simpan sekarang (tidak ditampilkan lagi), lalu ganti di halaman Profil.');

        return self::SUCCESS;
    }
}
