<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Akun demo dipakai bersama, jadi profil dan passwordnya tidak boleh diubah pengunjung. */
class BlockDemoAccount
{
    private const MESSAGE = 'Akun demo dipakai bersama, jadi profil dan passwordnya tidak bisa diubah.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->is_demo) {
            return $next($request);
        }

        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => self::MESSAGE], 403)
            : back()->with('error', self::MESSAGE);
    }
}
