<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Halaman pemasangan tanpa grup "web": harus bisa dibuka sebelum tabel sesi & cache dibuat.
        then: fn () => Route::group([], __DIR__.'/../routes/setup.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Proxy yang dipercaya diatur di config/trustedproxy.php (TRUSTED_PROXIES).

        // Ganti password mengeluarkan sesi web di perangkat lain.
        $middleware->authenticateSessions();

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'active' => \App\Http\Middleware\EnsureAccountActive::class,
            'not-demo' => \App\Http\Middleware\BlockDemoAccount::class,
        ]);

        // Pengguna yang sudah login dan membuka /login diarahkan ke dashboard-nya.
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->homeRoute());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
