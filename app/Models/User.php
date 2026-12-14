<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'phone', 'vehicle_plate', 'is_online', 'lat', 'lng', 'location_updated_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_PASSENGER = 'passenger';
    public const ROLE_DRIVER = 'driver';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_online' => 'boolean',
            'lat' => 'float',
            'lng' => 'float',
            'location_updated_at' => 'datetime',
        ];
    }

    public function isDriver(): bool
    {
        return $this->role === self::ROLE_DRIVER;
    }

    public function isPassenger(): bool
    {
        return $this->role === self::ROLE_PASSENGER;
    }

    /** Perjalanan yang dipesan (sebagai penumpang). */
    public function ridesAsPassenger(): HasMany
    {
        return $this->hasMany(Ride::class, 'passenger_id');
    }

    /** Perjalanan yang diantar (sebagai driver). */
    public function ridesAsDriver(): HasMany
    {
        return $this->hasMany(Ride::class, 'driver_id');
    }

    /**
     * Rata-rata rating driver dari semua perjalanan yang sudah dinilai.
     *
     * @return array{avg: float|null, count: int}
     */
    public function ratingSummary(): array
    {
        if (! $this->isDriver()) {
            return ['avg' => null, 'count' => 0];
        }

        $row = $this->ridesAsDriver()
            ->whereNotNull('rating')
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as total')
            ->toBase()
            ->first();

        $count = (int) ($row->total ?? 0);

        return [
            'avg' => $count > 0 ? round((float) $row->avg_rating, 1) : null,
            'count' => $count,
        ];
    }

    /** URL dashboard sesuai peran. */
    public function homeRoute(): string
    {
        return $this->isDriver() ? route('driver.dashboard') : route('passenger.dashboard');
    }
}
