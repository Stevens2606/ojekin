<?php

namespace App\Services\Payment;

use App\Models\Topup;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Midtrans Snap tanpa package tambahan (cukup HTTP client Laravel).
 * Sandbox: https://dashboard.sandbox.midtrans.com  -> Settings -> Access Keys.
 */
class Midtrans
{
    public static function configured(): bool
    {
        return filled(config('services.midtrans.server_key'));
    }

    public static function production(): bool
    {
        return (bool) config('services.midtrans.production', false);
    }

    public static function clientKey(): ?string
    {
        return config('services.midtrans.client_key');
    }

    public static function snapJsUrl(): string
    {
        return self::production() ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js';
    }

    private static function snapUrl(): string
    {
        return self::production() ? 'https://app.midtrans.com/snap/v1/transactions' : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    }

    private static function apiUrl(): string
    {
        return self::production() ? 'https://api.midtrans.com/v2' : 'https://api.sandbox.midtrans.com/v2';
    }

    private static function http()
    {
        return Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
            ->acceptJson()->asJson()->timeout(15);
    }

    /** Buat transaksi Snap. Mengembalikan ['token' => ..., 'redirect_url' => ...]. */
    public static function createSnap(Topup $topup, User $user): array
    {
        $res = self::http()->post(self::snapUrl(), [
            'transaction_details' => ['order_id' => $topup->order_id, 'gross_amount' => $topup->amount],
            'item_details' => [[
                'id' => 'topup', 'price' => $topup->amount, 'quantity' => 1, 'name' => 'Isi saldo OjekinPay',
            ]],
            'customer_details' => array_filter([
                'first_name' => mb_substr($user->name, 0, 50),
                'email' => $user->email,
                'phone' => $user->phone,
            ]),
            'callbacks' => ['finish' => route('wallet.index', ['topup' => $topup->id])],
        ]);

        if (! $res->successful() || ! $res->json('token')) {
            $msg = $res->json('error_messages.0') ?? ('HTTP '.$res->status());
            throw new RuntimeException($msg);
        }

        return ['token' => $res->json('token'), 'redirect_url' => $res->json('redirect_url')];
    }

    /** Tanya status transaksi ke Midtrans (dipakai karena localhost tidak bisa menerima notifikasi). */
    public static function status(string $orderId): array
    {
        $res = self::http()->get(self::apiUrl().'/'.rawurlencode($orderId).'/status');
        if (! $res->successful()) {
            throw new RuntimeException('HTTP '.$res->status());
        }

        return $res->json() ?? [];
    }

    /** Cek tanda tangan notifikasi: sha512(order_id + status_code + gross_amount + server_key). */
    public static function validSignature(array $payload): bool
    {
        $expected = hash('sha512',
            ($payload['order_id'] ?? '').($payload['status_code'] ?? '').($payload['gross_amount'] ?? '').config('services.midtrans.server_key'));

        return isset($payload['signature_key']) && hash_equals($expected, (string) $payload['signature_key']);
    }
}
