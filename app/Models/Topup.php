<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Topup extends Model
{
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const FAILED = 'failed';

    protected $fillable = ['user_id', 'order_id', 'amount', 'method', 'status', 'payment_type', 'snap_token', 'redirect_url', 'paid_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PAID => 'Berhasil',
            self::FAILED => 'Gagal / kedaluwarsa',
            default => 'Menunggu pembayaran',
        };
    }

    public function toClientArray(): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'amount' => $this->amount,
            'amount_label' => Money::rupiah($this->amount),
            'method' => $this->method,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'payment_type' => $this->payment_type,
            'snap_token' => $this->status === self::PENDING ? $this->snap_token : null,
            'redirect_url' => $this->status === self::PENDING ? $this->redirect_url : null,
            'created_label' => $this->created_at?->translatedFormat('d M Y, H:i'),
        ];
    }
}
