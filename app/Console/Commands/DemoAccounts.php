<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoAccounts extends Command
{
    /** Sengaja diumumkan di halaman masuk; tidak pernah dipakai untuk admin. */
    public const PASSWORD = 'password';

    private const ACCOUNTS = [
        ['email' => 'penumpang@demo.test', 'name' => 'Budi Penumpang', 'phone' => '081200000001', 'role' => User::ROLE_PASSENGER],
        ['email' => 'driver@demo.test', 'name' => 'Andi Driver', 'phone' => '081200000002', 'role' => User::ROLE_DRIVER,
            'vehicle_plate' => 'B 1234 OJK', 'lat' => -6.1754, 'lng' => 106.8272],
    ];

    protected $signature = 'ojekin:akun-demo {--blokir : Blokir akun demo dan keluarkan semua pemakainya}';

    protected $description = 'Buat / pulihkan akun demo penumpang & driver untuk server publik (tanpa admin)';

    public function handle(): int
    {
        if ($this->option('blokir')) {
            $demo = User::where('is_demo', true)->get();
            $demo->each(fn (User $u) => $u->setAccountStatus(User::STATUS_SUSPENDED, 'akun demo ditutup'));
            $this->info($demo->count().' akun demo diblokir.');

            return self::SUCCESS;
        }

        $taken = User::whereIn('email', array_column(self::ACCOUNTS, 'email'))->where('is_demo', false)->pluck('email');
        if ($taken->isNotEmpty()) {
            $this->error('Sudah dipakai akun biasa: '.$taken->implode(', ').'. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        DB::transaction(function () {
            foreach (self::ACCOUNTS as $account) {
                User::firstOrNew(['email' => $account['email']])->forceFill($account + [
                    'password' => self::PASSWORD,
                    'status' => User::STATUS_ACTIVE,
                    'status_reason' => null,
                    'is_demo' => true,
                ])->save();
            }
        });
        $this->info('Akun demo siap: '.implode(', ', array_column(self::ACCOUNTS, 'email')).' (password: '.self::PASSWORD.').');

        return self::SUCCESS;
    }
}
