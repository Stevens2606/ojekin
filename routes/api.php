<?php

/*
|--------------------------------------------------------------------------
| API untuk aplikasi mobile Ojekin (Flutter) — semua di bawah /api/v1
|--------------------------------------------------------------------------
| Login mengembalikan token. Kirim di setiap permintaan:
|   Authorization: Bearer <token>
|   Accept: application/json
|
| Logika pesanan memakai controller yang sama dengan web, jadi aturan
| bisnisnya (harga di server, terima aman, urutan status) tetap satu.
*/

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\PassengerController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

// Cron lewat URL untuk hosting tanpa SSH (Plesk: Scheduled Tasks > Fetch a URL). Tanpa sesi, 404 tanpa token.
Route::get('/cron/{token}', CronController::class)->middleware('throttle:10,1,cron')->name('api.cron');

Route::prefix('v1')->name('api.')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login');
    Route::post('/daftar', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('register');
    Route::post('/lupa-password', [PasswordResetController::class, 'send'])
        ->middleware('throttle:5,1,lupa-password')->name('password.email');
    Route::post('/ganti-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:10,1,ganti-password')->name('password.update');

    Route::middleware(['auth:api', 'active', 'throttle:120,1'])->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        Route::get('/riwayat', [AccountController::class, 'history'])->name('history');
        Route::get('/profil', [AccountController::class, 'profile'])->name('profile');
        Route::put('/profil', [AccountController::class, 'updateProfile'])->middleware('not-demo')->name('profile.update');
        Route::put('/profil/password', [AccountController::class, 'updatePassword'])
            ->middleware(['throttle:6,1', 'not-demo'])->name('profile.password');
        Route::get('/pengguna/{user}', [ProfileController::class, 'public'])->name('users.profile');
        Route::get('/rute', [RouteController::class, 'show'])->name('route');

        Route::get('/saldo', [WalletController::class, 'show'])->name('wallet.show');
        Route::post('/saldo/isi', [WalletController::class, 'topup'])->middleware('throttle:10,1')->name('wallet.topup');
        Route::post('/saldo/isi/{topup}/cek', [WalletController::class, 'check'])->middleware('throttle:30,1')->name('wallet.check');
        Route::get('/pesanan/{ride}/chat', [ChatController::class, 'index'])->name('chat.index');
        Route::post('/pesanan/{ride}/chat', [ChatController::class, 'store'])->middleware('throttle:30,1')->name('chat.store');

        // Penumpang
        Route::middleware('role:passenger')->prefix('penumpang')->name('passenger.')->group(function () {
            Route::get('/beranda', [HomeController::class, 'passenger'])->name('home');
            Route::post('/estimasi', [PassengerController::class, 'quote'])->name('quote');
            Route::post('/pesan', [PassengerController::class, 'store'])->name('rides.store');
            Route::get('/pesanan-aktif', [PassengerController::class, 'current'])->name('rides.current');
            Route::post('/pesanan/{ride}/batal', [PassengerController::class, 'cancel'])->name('rides.cancel');
            Route::post('/pesanan/{ride}/nilai', [PassengerController::class, 'rate'])
                ->middleware('throttle:20,1')->name('rides.rate');
        });

        // Driver
        Route::middleware('role:driver')->prefix('driver')->name('driver.')->group(function () {
            Route::get('/beranda', [HomeController::class, 'driver'])->name('home');
            Route::post('/status', [DriverController::class, 'toggleOnline'])->name('status');
            Route::post('/lokasi', [DriverController::class, 'updateLocation'])->name('location');
            Route::get('/simulasi/pesanan-terdekat', [DriverController::class, 'simulationTarget'])->name('simulation.target');
            Route::get('/pesanan', [DriverController::class, 'feed'])->name('feed');
            Route::post('/pesanan/{ride}/terima', [DriverController::class, 'accept'])->name('rides.accept');
            Route::post('/pesanan/{ride}/tiba', [DriverController::class, 'arrive'])->name('rides.arrive');
            Route::post('/pesanan/{ride}/batal', [DriverController::class, 'noShow'])->name('rides.no_show');
            Route::post('/pesanan/{ride}/jemput', [DriverController::class, 'pickup'])->name('rides.pickup');
            Route::post('/pesanan/{ride}/selesai', [DriverController::class, 'complete'])->name('rides.complete');
        });
    });
});
