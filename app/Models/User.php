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

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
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

    /** Inisial nama untuk avatar, mis. "Budi Penumpang" -> "BP". */
    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))->filter()->take(2)
            ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    }

    /** Apakah dua pengguna pernah berada di perjalanan yang sama (penumpang & driver). */
    public function sharesRideWith(User $other): bool
    {
        if ($this->id === $other->id) {
            return true;
        }

        return Ride::query()
            ->where(fn ($q) => $q->where('passenger_id', $this->id)->where('driver_id', $other->id))
            ->orWhere(fn ($q) => $q->where('passenger_id', $other->id)->where('driver_id', $this->id))
            ->exists();
    }

    /**
     * Data profil yang aman ditampilkan ke pengguna lain (tanpa email/lokasi).
     *
     * @return array<string, mixed>
     */
    public function publicProfile(): array
    {
        $rides = $this->isDriver() ? $this->ridesAsDriver() : $this->ridesAsPassenger();
        $completed = (clone $rides)->where('status', Ride::COMPLETED)->count();

        $profile = [
            'id' => $this->id,
            'name' => $this->name,
            'initials' => $this->initials(),
            'role' => $this->role,
            'role_label' => $this->isDriver() ? 'Driver' : 'Penumpang',
            'member_since' => $this->created_at?->translatedFormat('F Y'),
            'completed_trips' => $completed,
        ];

        if ($this->isDriver()) {
            $profile['vehicle_plate'] = $this->vehicle_plate;
            $profile['rating'] = $this->ratingSummary();
            $profile['rating_breakdown'] = $this->ratingBreakdown();
            $profile['reviews'] = $this->ridesAsDriver()
                ->whereNotNull('rating')
                ->with('passenger:id,name')
                ->latest('rated_at')
                ->limit(5)
                ->get()
                ->map(fn (Ride $r) => [
                    'rating' => $r->rating,
                    'review' => $r->review,
                    'by' => $r->passenger ? explode(' ', $r->passenger->name)[0] : 'Penumpang',
                    'date' => $r->rated_at?->translatedFormat('d M Y'),
                ])->all();
        } else {
            $profile['cancelled_trips'] = $this->ridesAsPassenger()->where('status', Ride::CANCELLED)->count();
            $profile['ratings_given'] = $this->ridesAsPassenger()->whereNotNull('rating')->count();
        }

        return $profile;
    }

    /** Jumlah penilaian per bintang (5..1) untuk driver. */
    public function ratingBreakdown(): array
    {
        $counts = $this->ridesAsDriver()->whereNotNull('rating')
            ->selectRaw('rating, COUNT(*) as total')->groupBy('rating')
            ->pluck('total', 'rating');

        $out = [];
        foreach ([5, 4, 3, 2, 1] as $star) {
            $out[$star] = (int) ($counts[$star] ?? 0);
        }

        return $out;
    }

    /** URL dashboard sesuai peran. */
    public function homeRoute(): string
    {
        return $this->isDriver() ? route('driver.dashboard') : route('passenger.dashboard');
    }
}
