<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Akun contoh untuk laptop. Password semuanya: "password", jadi tidak dibuat di production
     * (di sana pakai ojekin:buat-admin dan ojekin:akun-demo).
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Akun contoh tidak dibuat di production. Pakai ojekin:buat-admin dan ojekin:akun-demo.');

            return;
        }

        User::updateOrCreate(
            ['email' => 'admin@demo.test'],
            [
                'name' => 'Admin Ojekin',
                'password' => 'password',
                'role' => User::ROLE_ADMIN,
                'status' => User::STATUS_ACTIVE,
                'phone' => '081200000000',
            ],
        );

        User::updateOrCreate(
            ['email' => 'penumpang@demo.test'],
            [
                'name' => 'Budi Penumpang',
                'password' => 'password',
                'role' => User::ROLE_PASSENGER,
                'status' => User::STATUS_ACTIVE,
                'phone' => '081200000001',
            ],
        );

        User::updateOrCreate(
            ['email' => 'driver@demo.test'],
            [
                'name' => 'Andi Driver',
                'password' => 'password',
                'role' => User::ROLE_DRIVER,
                'status' => User::STATUS_ACTIVE,
                'phone' => '081200000002',
                'vehicle_plate' => 'B 1234 OJK',
                'is_online' => false,
                // Posisi awal: sekitar Monas, Jakarta
                'lat' => -6.1754,
                'lng' => 106.8272,
                'location_updated_at' => now(),
            ],
        );
    }
}
