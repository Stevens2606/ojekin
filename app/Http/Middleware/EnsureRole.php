<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian: ->middleware('role:driver') atau ->middleware('role:passenger')
 * Penumpang tidak bisa membuka halaman driver, dan sebaliknya.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        if (! $user || $user->role !== $role) {
            if ($request->expectsJson()) {
                abort(403, 'Halaman ini bukan untuk peran Anda.');
            }

            return $user
                ? redirect($user->homeRoute())->with('error', 'Halaman itu bukan untuk peran Anda.')
                : redirect()->route('login');
        }

        return $next($request);
    }
}
