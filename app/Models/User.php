<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password', 'role', 'status', 'status_reason', 'status_changed_at', 'phone', 'vehicle_plate', 'is_online', 'lat', 'lng', 'location_updated_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_PASSENGER = 'passenger';
    public const ROLE_DRIVER = 'driver';
    public const ROLE_ADMIN = 'admin';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_PENDING = 'pending';      // driver baru, menunggu verifikasi admin
    public const STATUS_SUSPENDED = 'suspended';  // diblokir admin

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_online' => 'boolean',
            'is_demo' => 'boolean',
            'lat' => 'float',
            'lng' => 'float',
            'location_updated_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'balance' => 'integer',
            'cancel_fee_due' => 'integer',
        ];
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    /** Boleh memakai mode simulasi & isi saldo demo (lihat config/ojekin.php). */
    public function canSimulate(): bool
    {
        $mode = config('ojekin.simulation');

        return $mode === 'demo' ? (bool) $this->is_demo : filter_var($mode, FILTER_VALIDATE_BOOLEAN);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isActive(): bool
    {
        return ($this->status ?? self::STATUS_ACTIVE) === self::STATUS_ACTIVE;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_DRIVER => 'Driver',
            default => 'Penumpang',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Menunggu verifikasi',
            self::STATUS_SUSPENDED => 'Diblokir',
            default => 'Aktif',
        };
    }

    /** Ubah status akun (dipakai admin). Driver yang tidak aktif otomatis offline. */
    public function setAccountStatus(string $status, ?string $reason = null): void
    {
        $this->forceFill([
            'status' => $status,
            'status_reason' => $reason,
            'status_changed_at' => now(),
            'is_online' => $status === self::STATUS_ACTIVE ? $this->is_online : false,
        ])->save();

        if ($status === self::STATUS_SUSPENDED) {
            $this->apiTokens()->delete(); // keluarkan dari aplikasi mobile
        }
    }

    public function isDriver(): bool
    {
        return $this->role === self::ROLE_DRIVER;
    }

    /** Posisi driver masih baru, jadi jaraknya bisa dipercaya. */
    public function hasFreshLocation(): bool
    {
        return $this->location_updated_at !== null && $this->location_updated_at->gt(self::locationCutoff());
    }

    /** Driver online yang posisinya masih baru. */
    public function scopeAvailableDrivers(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_DRIVER)->where('is_online', true)
            ->where('location_updated_at', '>', self::locationCutoff());
    }

    private static function locationCutoff(): \Illuminate\Support\Carbon
    {
        return now()->subMinutes(config('ojekin.expire.driver_location_minutes'));
    }

    public function isPassenger(): bool
    {
        return $this->role === self::ROLE_PASSENGER;
    }

    /** Perjalanan yang dipesan (sebagai penumpang). */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function ridesAsPassenger(): HasMany
    {
        return $this->hasMany(Ride::class, 'passenger_id');
    }

    /** Perjalanan yang diantar (sebagai driver). */
    public function ridesAsDriver(): HasMany
    {
        return $this->hasMany(Ride::class, 'driver_id');
    }

    /** Total uang dari perjalanan selesai: pendapatan bersih (driver) atau pengeluaran (penumpang). */
    public function totalMoney(): int
    {
        return (int) ($this->isDriver()
            ? $this->ridesAsDriver()->where('status', Ride::COMPLETED)->sum(DB::raw(Ride::NET_EARNING_SQL))
            : $this->ridesAsPassenger()->where('status', Ride::COMPLETED)->sum('price'));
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
        return match ($this->role) {
            self::ROLE_ADMIN => route('admin.dashboard'),
            self::ROLE_DRIVER => route('driver.dashboard'),
            default => route('passenger.dashboard'),
        };
    }
}
