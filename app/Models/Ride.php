<?php

namespace App\Models;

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

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    /** Penumpang boleh menilai: perjalanan selesai, ada driver, dan belum dinilai. */
    public function canBeRated(): bool
    {
        return $this->status === self::COMPLETED && $this->driver_id !== null && $this->rating === null;
    }

    public function statusLabel(): string
    {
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
            'created_at' => $this->created_at?->toIso8601String(),
            'created_label' => $this->created_at?->translatedFormat('d M Y, H:i'),
        ];
    }
}
