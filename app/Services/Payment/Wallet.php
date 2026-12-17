<?php

namespace App\Services\Payment;

use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Saldo OjekinPay. Setiap perubahan saldo SELALU lewat sini supaya
 * saldo di tabel users dan riwayat di wallet_transactions selalu cocok.
 */
class Wallet
{
    /**
     * Tambah (amount > 0) atau kurangi (amount < 0) saldo, lalu catat riwayatnya.
     * Dipanggil di dalam transaksi DB; baris user dikunci agar aman dari dua permintaan bersamaan.
     */
    public static function post(int $userId, int $amount, string $type, string $description, ?int $rideId = null, ?int $topupId = null): WalletTransaction
    {
        return DB::transaction(function () use ($userId, $amount, $type, $description, $rideId, $topupId) {
            $balance = (int) User::whereKey($userId)->lockForUpdate()->value('balance');
            $after = $balance + $amount;
            User::whereKey($userId)->update(['balance' => $after]);

            return WalletTransaction::create([
                'user_id' => $userId,
                'ride_id' => $rideId,
                'topup_id' => $topupId,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $after,
                'description' => mb_substr($description, 0, 255),
            ]);
        });
    }

    public static function balance(int $userId): int
    {
        return (int) User::whereKey($userId)->value('balance');
    }
}
