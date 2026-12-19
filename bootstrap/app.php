<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Percayai header X-Forwarded-* dari tunnel HTTPS (Cloudflare Tunnel / ngrok)
        // atau hosting, supaya URL yang dibuat Laravel memakai https:// (tanpa ini
        // CSS/JS diblokir browser sebagai "mixed content" dan GPS tidak jalan).
        $middleware->trustProxies(at: '*');

        // Ganti password mengeluarkan sesi web di perangkat lain.
        $middleware->authenticateSessions();

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'active' => \App\Http\Middleware\EnsureAccountActive::class,
        ]);

        // Pengguna yang sudah login dan membuka /login diarahkan ke dashboard-nya.
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->homeRoute());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
