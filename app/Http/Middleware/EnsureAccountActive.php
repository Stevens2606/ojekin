<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang diblokir admin langsung dikeluarkan, walau sedang login.
 * (Driver "menunggu verifikasi" tetap boleh masuk, hanya tidak bisa online.)
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isSuspended()) {
            $message = 'Akunmu diblokir admin'.($user->status_reason ? ': '.$user->status_reason : '.');

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        return $next($request);
    }
}
