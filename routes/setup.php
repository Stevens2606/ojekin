<?php

/*
| Pengganti terminal untuk hosting tanpa SSH (docs/HOSTING.md). 404 selama OJEKIN_SETUP_TOKEN kosong.
| Sengaja tanpa sesi, CSRF, dan throttle: semuanya butuh tabel database yang justru dibuat di sini.
| Token rahasia di URL sudah mencegah permintaan palsu dari situs lain.
*/

use App\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

Route::get('/pasang/{token}', [SetupController::class, 'show'])->name('setup');
Route::post('/pasang/{token}', [SetupController::class, 'run'])->name('setup.run');
