<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Akun demo. Password keduanya: "password".
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'penumpang@demo.test'],
            [
                'name' => 'Budi Penumpang',
                'password' => 'password',
                'role' => User::ROLE_PASSENGER,
                'phone' => '081200000001',
            ],
        );

        User::updateOrCreate(
            ['email' => 'driver@demo.test'],
            [
                'name' => 'Andi Driver',
                'password' => 'password',
                'role' => User::ROLE_DRIVER,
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
