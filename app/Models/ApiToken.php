<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Token login aplikasi mobile. Token asli hanya diberikan sekali saat login;
 * yang disimpan di database hanya hash-nya, jadi bocornya database tidak
 * membocorkan token.
 */
class ApiToken extends Model
{
    protected $fillable = ['user_id', 'name', 'token_hash', 'last_used_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Buat token baru untuk pengguna; mengembalikan token asli (teks). */
    public static function issue(User $user, string $name): string
    {
        $plain = $user->id.'|'.Str::random(48);

        static::create([
            'user_id' => $user->id,
            'name' => Str::limit($name, 100, ''),
            'token_hash' => hash('sha256', $plain),
        ]);

        return $plain;
    }

    /** Token yang dipakai permintaan ini (dari header Authorization: Bearer). */
    public static function current(\Illuminate\Http\Request $request): ?self
    {
        return static::findByPlain($request->bearerToken());
    }

    public static function findByPlain(?string $plain): ?self
    {
        if (! $plain || strlen($plain) > 120) {
            return null;
        }

        return static::with('user')->where('token_hash', hash('sha256', $plain))->first();
    }
}
