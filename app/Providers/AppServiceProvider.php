<?php

namespace App\Providers;

use App\Models\ApiToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
    }
}
