<?php

use App\Console\Commands\CheckHosting;
use App\Services\ExpiredRides;
use App\Services\RideDispatcher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Semua tugas terjadwal memakai Schedule::call, jadi berjalan di proses yang sama. Schedule::command
 * membuka proses baru (proc_open), yang dimatikan di hosting seperti HelioHost.
 * Di server: cron "php artisan schedule:run", atau buka /api/cron/{OJEKIN_CRON_TOKEN} (docs/HOSTING.md).
 * Di laptop: php artisan schedule:work
 */
Artisan::command('ojekin:batalkan-kedaluwarsa', function () {
    $this->info(ExpiredRides::cancel().' pesanan kedaluwarsa dibatalkan.');
})->purpose('Batalkan pesanan yang terlalu lama mencari driver');

// Pesanan yang terlalu lama mencari driver. Juga dibatalkan saat penumpangnya membuka aplikasi.
// Kunci pendek: kalau permintaan cron terhenti di tengah jalan, kuncinya tidak tertahan sampai 24 jam.
Schedule::call(fn () => ExpiredRides::cancel())->name('ojekin-kedaluwarsa')->everyMinute()->withoutOverlapping(2);

// Pindahkan tawaran yang tidak diterima ke driver berikutnya. Saat ada yang membuka aplikasi, giliran sudah
// dimajukan tiap kali data diambil; ini hanya cadangan (hosting gratis melarang proses 24 jam).
Schedule::call(fn () => RideDispatcher::advanceAll())->name('ojekin-penawaran')->everyMinute()->withoutOverlapping(1);

// Tanda bahwa cron berjalan, dibaca ojekin:cek-hosting.
Schedule::call(fn () => Cache::put(CheckHosting::HEARTBEAT, now()->timestamp, now()->addDay()))->name('ojekin-detak')->everyMinute();

// Sama dengan auth:clear-resets. Jam 00:00 ikut terpanggil selama jarak cron membagi habis 60 menit.
Schedule::call(fn () => Password::broker()->getRepository()->deleteExpired())->name('ojekin-hapus-token-reset')->daily();

/*
 * Cek apakah server bisa mengambil rute jalan dari OSRM.
 * Jalankan: php artisan ojekin:cek-rute
 */
Artisan::command('ojekin:cek-rute', function () {
    $base = rtrim((string) config('services.osrm.url'), '/');
    if ($base === '') {
        $this->warn('OSRM_URL kosong di .env, jadi aplikasi memakai perkiraan garis lurus × 1,3.');

        return 1;
    }

    // Monas -> Bundaran HI
    $url = $base.'/route/v1/'.config('services.osrm.profile', 'driving').'/106.8272,-6.1754;106.8230,-6.1951';
    $this->line("Menghubungi: {$url}");

    try {
        $res = \Illuminate\Support\Facades\Http::timeout((int) config('services.osrm.timeout', 5))
            ->acceptJson()->get($url, ['overview' => 'false']);
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        $this->error('GAGAL: '.$msg);

        if (str_contains($msg, 'cURL error 60') || str_contains($msg, 'SSL certificate') || str_contains($msg, 'local issuer')) {
            $this->newLine();
            $this->warn('Penyebab: PHP belum punya daftar sertifikat SSL (umum di Windows).');
            $this->line('Cara memperbaiki:');
            $this->line('  1. Unduh https://curl.se/ca/cacert.pem, simpan misalnya di C:\\php\\extras\\ssl\\cacert.pem');
            $this->line('  2. Buka php.ini (lokasinya: jalankan "php --ini"), lalu isi:');
            $this->line('       curl.cainfo = "C:\\php\\extras\\ssl\\cacert.pem"');
            $this->line('       openssl.cafile = "C:\\php\\extras\\ssl\\cacert.pem"');
            $this->line('  3. Tutup lalu jalankan ulang "php artisan serve".');
        } elseif (str_contains($msg, 'timed out') || str_contains($msg, 'cURL error 28')) {
            $this->warn('Penyebab: OSRM terlalu lama menjawab. Coba lagi, atau naikkan OSRM_TIMEOUT di .env.');
        } elseif (str_contains($msg, 'resolve host') || str_contains($msg, 'cURL error 6')) {
            $this->warn('Penyebab: tidak ada internet / DNS tidak bisa menemukan server OSRM.');
        }

        return 1;
    }

    if (! $res->ok() || $res->json('code') !== 'Ok') {
        $this->error('GAGAL: OSRM menjawab HTTP '.$res->status().' '.substr($res->body(), 0, 200));

        return 1;
    }

    $km = round($res->json('routes.0.distance') / 1000, 2);
    $this->info("BERHASIL. Rute Monas -> Bundaran HI: {$km} km lewat jalan.");
    $this->line('Jalankan "php artisan cache:clear" supaya kegagalan sebelumnya tidak tersimpan.');

    return 0;
})->purpose('Cek koneksi server ke OSRM (rute jalan)');
