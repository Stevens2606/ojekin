<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Guard "api": login aplikasi mobile dengan header
        // "Authorization: Bearer <token>" (lihat App\Models\ApiToken).
        Auth::viaRequest('ojekin-token', function (Request $request) {
            $token = ApiToken::findByPlain($request->bearerToken());
            if (! $token || ! $token->user) {
                return null;
            }

            // Catat pemakaian paling sering tiap menit (hemat query saat polling).
            if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinute())) {
                $token->forceFill(['last_used_at' => now()])->saveQuietly();
            }

            return $token->user;
        });

        // Tautan tetap https walau proxy hosting tidak meneruskan X-Forwarded-Proto.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceHttps();
        }

        $this->configurePasswordResetMail();
    }

    private function configurePasswordResetMail(): void
    {
        // Alamat dari APP_URL, bukan dari permintaan: header Host / X-Forwarded-Host
        // bisa dipalsukan untuk mengarahkan tautan ke situs lain.
        $resetUrl = fn (User $user, string $token) => rtrim(config('app.url'), '/')
            .route('password.reset', ['token' => $token, 'email' => $user->email], false);

        ResetPassword::createUrlUsing($resetUrl);
        ResetPassword::toMailUsing(fn (User $user, string $token) => (new MailMessage)
            ->subject('Ganti password Ojekin')
            ->greeting('Halo, '.$user->name.'!')
            ->line('Kami menerima permintaan untuk mengganti password akun Ojekin-mu.')
            ->action('Buat password baru', $resetUrl($user, $token))
            ->line('Tautan ini berlaku '.config('auth.passwords.users.expire').' menit dan hanya bisa dipakai sekali.')
            ->line('Kalau kamu tidak memintanya, abaikan email ini. Password-mu tidak berubah.')
            ->salutation('Salam, Ojekin'));
    }
}
