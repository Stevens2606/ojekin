<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    public const LABELS = [
        'topup' => 'Isi saldo',
        'ride_payment' => 'Bayar perjalanan',
        'refund' => 'Pengembalian dana',
        'ride_income' => 'Pendapatan perjalanan',
        'commission' => 'Komisi aplikasi',
    ];

    protected $fillable = ['user_id', 'ride_id', 'topup_id', 'type', 'amount', 'balance_after', 'description'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'balance_after' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    public function toClientArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => self::LABELS[$this->type] ?? $this->type,
            'amount' => $this->amount,
            'amount_label' => ($this->amount >= 0 ? '+' : '−').Money::rupiah(abs($this->amount)),
            'balance_after' => $this->balance_after,
            'description' => $this->description,
            'ride_id' => $this->ride_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'created_label' => $this->created_at?->translatedFormat('d M Y, H:i'),
        ];
    }
}
