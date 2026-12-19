<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Admin\RideController as AdminRides;
use App\Http\Controllers\Admin\UserController as AdminUsers;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\PassengerController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check() ? redirect(Auth::user()->homeRoute()) : redirect()->route('login');
});

// Notifikasi pembayaran dari server Midtrans (tanpa login & tanpa CSRF, diverifikasi dengan tanda tangan).
Route::post('/midtrans/notifikasi', [WalletController::class, 'notify'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:60,1')->name('midtrans.notify');

// ---------- Tamu (belum login) ----------
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/daftar', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/daftar', [AuthController::class, 'register']);
    Route::get('/lupa-password', [PasswordResetController::class, 'showForgot'])->name('password.request');
    Route::post('/lupa-password', [PasswordResetController::class, 'send'])
        ->middleware('throttle:5,1,lupa-password')->name('password.email');
});

// Tautan dari email: harus tetap terbuka walau browser itu masih masuk.
Route::get('/ganti-password/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
Route::post('/ganti-password', [PasswordResetController::class, 'reset'])
    ->middleware('throttle:10,1,ganti-password')->name('password.update');

// ---------- Sudah login ----------
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/riwayat', [HistoryController::class, 'index'])->name('history');
    Route::get('/profil', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profil', [ProfileController::class, 'update'])->middleware('not-demo')->name('profile.update');
    Route::put('/profil/password', [ProfileController::class, 'updatePassword'])
        ->middleware(['throttle:6,1', 'not-demo'])->name('profile.password');
    Route::get('/pengguna/{user}', [ProfileController::class, 'public'])
        ->middleware('throttle:60,1')->name('users.profile');
    // Chat penumpang <-> driver (keduanya memakai rute yang sama)
    Route::get('/pesanan/{ride}/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('/pesanan/{ride}/chat', [ChatController::class, 'store'])->middleware('throttle:30,1')->name('chat.store');
    // Saldo OjekinPay (penumpang & driver)
    Route::get('/saldo', [WalletController::class, 'index'])->name('wallet.index');
    Route::get('/saldo/data', [WalletController::class, 'show'])->name('wallet.show');
    Route::post('/saldo/isi', [WalletController::class, 'topup'])->middleware('throttle:10,1')->name('wallet.topup');
    Route::post('/saldo/isi/{topup}/cek', [WalletController::class, 'check'])->middleware('throttle:30,1')->name('wallet.check');

    Route::get('/rute', [RouteController::class, 'show'])->middleware('throttle:60,1')->name('route');

    // Penumpang
    Route::middleware('role:passenger')->prefix('penumpang')->name('passenger.')->group(function () {
        Route::get('/', [PassengerController::class, 'home'])->name('dashboard');
        Route::get('/pesan-ojek', [PassengerController::class, 'book'])->name('book');
        Route::post('/estimasi', [PassengerController::class, 'quote'])->name('quote');
        Route::post('/pesan', [PassengerController::class, 'store'])->name('rides.store');
        Route::get('/pesanan-aktif', [PassengerController::class, 'current'])->name('rides.current');
        Route::post('/pesanan/{ride}/batal', [PassengerController::class, 'cancel'])->name('rides.cancel');
        Route::post('/pesanan/{ride}/nilai', [PassengerController::class, 'rate'])
            ->middleware('throttle:20,1')->name('rides.rate');
    });

    // Admin
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminDashboard::class, 'index'])->name('dashboard');
        Route::get('/peta-langsung', [AdminDashboard::class, 'live'])->name('live');
        Route::get('/pengguna', [AdminUsers::class, 'index'])->name('users');
        Route::get('/pengguna/{user}', [AdminUsers::class, 'show'])->name('users.show');
        Route::post('/pengguna/{user}/status', [AdminUsers::class, 'updateStatus'])->name('users.status');
        Route::get('/pesanan', [AdminRides::class, 'index'])->name('rides');
        Route::get('/pesanan/{ride}', [AdminRides::class, 'show'])->name('rides.show');
        Route::post('/pesanan/{ride}/batal', [AdminRides::class, 'cancel'])->name('rides.cancel');
    });

    // Driver
    Route::middleware('role:driver')->prefix('driver')->name('driver.')->group(function () {
        Route::get('/', [DriverController::class, 'home'])->name('dashboard');
        Route::get('/peta', [DriverController::class, 'dashboard'])->name('map');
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
