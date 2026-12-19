<?php

namespace App\Models;

use App\Services\Payment\RidePayment;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ride extends Model
{
    public const SEARCHING = 'searching';
    public const ACCEPTED = 'accepted';
    public const PICKED_UP = 'picked_up';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    /** Status yang berarti perjalanan masih berjalan. */
    public const ACTIVE_STATUSES = [self::SEARCHING, self::ACCEPTED, self::PICKED_UP];

    /** Pendapatan bersih driver (setelah komisi). Pesanan lama sebelum ada komisi memakai harga penuh. */
    public const NET_EARNING_SQL = 'CASE WHEN driver_earning > 0 THEN driver_earning ELSE price END';

    public const STATUS_LABELS = [
        self::SEARCHING => 'Mencari driver',
        self::ACCEPTED => 'Driver menuju lokasi jemput',
        self::PICKED_UP => 'Dalam perjalanan',
        self::COMPLETED => 'Selesai',
        self::CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'passenger_id', 'driver_id',
        'pickup_lat', 'pickup_lng', 'pickup_address',
        'dest_lat', 'dest_lng', 'dest_address',
        'distance_km', 'price', 'status',
        'accepted_at', 'picked_up_at', 'completed_at',
        'rating', 'review', 'rated_at',
        'cancelled_by', 'cancel_reason', 'cancelled_at',
        'pickup_eta_at', 'arrived_at', 'cancel_fee', 'extra_fee',
        'payment_method', 'commission', 'driver_earning', 'paid_at',
        'open_to_all', 'offered_driver_id', 'offer_expires_at',
    ];

    /** Batas panjang ulasan (sama dengan kolom database). */
    public const REVIEW_MAX = 500;

    protected function casts(): array
    {
        return [
            'pickup_lat' => 'float',
            'pickup_lng' => 'float',
            'dest_lat' => 'float',
            'dest_lng' => 'float',
            'distance_km' => 'float',
            'price' => 'integer',
            'rating' => 'integer',
            'rated_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'pickup_eta_at' => 'datetime',
            'arrived_at' => 'datetime',
            'cancel_fee' => 'integer',
            'extra_fee' => 'integer',
            'commission' => 'integer',
            'driver_earning' => 'integer',
            'paid_at' => 'datetime',
            'open_to_all' => 'boolean',
            'offer_expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'passenger_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function messages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(RideMessage::class);
    }

    public function offers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(RideOffer::class);
    }

    /** Penumpang atau driver pesanan ini. */
    public function hasParticipant(User $user): bool
    {
        return $user->id === $this->passenger_id || ($this->driver_id !== null && $user->id === $this->driver_id);
    }

    /** Chat bisa dikirim setelah ada driver dan selama perjalanan belum selesai. */
    public function chatOpen(): bool
    {
        return $this->driver_id !== null && in_array($this->status, [self::ACCEPTED, self::PICKED_UP], true);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    /** Masih mencari driver dan belum kedaluwarsa. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::SEARCHING)->where('created_at', '>', self::searchCutoff());
    }

    /** Boleh diterima driver ini: sudah dibuka untuk semua, atau sedang ditawarkan kepadanya. */
    public function scopeAcceptableBy(Builder $query, User $driver): Builder
    {
        return $query->open()
            // Akun demo bisa dipakai siapa saja, jadi hanya boleh bertemu akun demo.
            ->whereHas('passenger', fn ($q) => $q->where('is_demo', (bool) $driver->is_demo))
            ->where(fn ($q) => $q->where('open_to_all', true)
                ->orWhere(fn ($w) => $w->where('offered_driver_id', $driver->id)->where('offer_expires_at', '>', now())));
    }

    /** Sisa detik tawaran khusus untuk satu driver; null kalau pesanan terbuka untuk semua. */
    public function offerSecondsLeft(): ?int
    {
        return $this->open_to_all || $this->offer_expires_at === null
            ? null
            : max(0, (int) ceil(now()->diffInSeconds($this->offer_expires_at, false)));
    }

    /** Sudah terlalu lama mencari driver. */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('status', self::SEARCHING)->where('created_at', '<=', self::searchCutoff());
    }

    private static function searchCutoff(): \Illuminate\Support\Carbon
    {
        return now()->subMinutes(config('ojekin.expire.search_minutes'));
    }

    /** Penumpang boleh menilai: perjalanan selesai, ada driver, dan belum dinilai. */
    public function canBeRated(): bool
    {
        return $this->status === self::COMPLETED && $this->driver_id !== null && $this->rating === null;
    }

    public function statusLabel(): string
    {
        if ($this->status === self::ACCEPTED && $this->arrived_at) {
            return 'Driver sudah tiba di titik jemput';
        }

        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Data yang dikirim ke JavaScript (polling). */
    public function toClientArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'pickup' => ['lat' => $this->pickup_lat, 'lng' => $this->pickup_lng, 'address' => $this->pickup_address],
            'dest' => ['lat' => $this->dest_lat, 'lng' => $this->dest_lng, 'address' => $this->dest_address],
            'distance_km' => $this->distance_km,
            'price' => $this->price,
            'price_label' => 'Rp '.number_format($this->price, 0, ',', '.'),
            'passenger' => $this->passenger ? [
                'id' => $this->passenger->id,
                'name' => $this->passenger->name,
                'phone' => $this->passenger->phone,
            ] : null,
            'driver' => $this->driver ? [
                'id' => $this->driver->id,
                'name' => $this->driver->name,
                'phone' => $this->driver->phone,
                'vehicle_plate' => $this->driver->vehicle_plate,
                'lat' => $this->driver->lat,
                'lng' => $this->driver->lng,
                'rating' => $this->driver->ratingSummary(),
            ] : null,
            'rating' => $this->rating,
            'review' => $this->review,
            'can_rate' => $this->canBeRated(),
            'cancelled_by' => $this->cancelled_by,
            'cancel_reason' => $this->cancel_reason,
            'cancel_fee' => (int) $this->cancel_fee,
            'extra_fee' => (int) $this->extra_fee,
            'payment_method' => $this->payment_method ?? RidePayment::CASH,
            'payment_label' => RidePayment::LABELS[$this->payment_method ?? RidePayment::CASH] ?? 'Tunai',
            'paid' => $this->paid_at !== null,
            'commission' => (int) $this->commission,
            'driver_earning' => (int) $this->driver_earning,
            'driver_earning_label' => Money::rupiah((int) $this->driver_earning),
            'arrived' => $this->arrived_at !== null,
            'arrived_at' => $this->arrived_at?->toIso8601String(),
            'wait_seconds_left' => \App\Services\CancellationPolicy::waitSecondsLeft($this),
            'cancel_policy' => \App\Services\CancellationPolicy::forPassenger($this),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_label' => $this->created_at?->translatedFormat('d M Y, H:i'),
        ];
    }
}
