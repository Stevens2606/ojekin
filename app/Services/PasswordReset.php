<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset as PasswordWasReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Lupa password: kirim tautan lewat email, lalu ganti password dengan tautan itu. Dipakai web & API. */
class PasswordReset
{
    public const SENT = 'Kalau email itu terdaftar, tautan untuk mengganti password sudah dikirim. Cek juga folder spam.';

    public const DONE = 'Password berhasil diganti. Silakan masuk dengan password baru.';

    private const INVALID = 'Tautan ganti password tidak berlaku atau sudah kedaluwarsa. Minta tautan baru.';

    /**
     * Email dikirim setelah jawaban selesai, jadi isi maupun lama jawaban
     * tidak menunjukkan apakah email itu terdaftar. Kegagalan kirim masuk ke log.
     */
    public static function sendLink(string $email): void
    {
        defer(function () use ($email) {
            // Password akun demo diumumkan dan dipakai bersama, jadi tidak boleh diganti.
            if (! User::where('email', $email)->where('is_demo', true)->exists()) {
                Password::sendResetLink(['email' => $email]);
            }
        });
    }

    /**
     * @param  array{email: string, token: string, password: string}  $credentials
     *
     * @throws ValidationException
     */
    public static function reset(array $credentials): void
    {
        $status = Password::reset($credentials, fn (User $user, string $password) => self::changePassword($user, $password));

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => self::INVALID]);
        }
    }

    /** Semua perangkat harus masuk lagi; sesi web dikeluarkan middleware AuthenticateSession. */
    private static function changePassword(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->apiTokens()->delete();
        });

        event(new PasswordWasReset($user));
    }
}
