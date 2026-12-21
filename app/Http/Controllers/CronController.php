<?php

namespace App\Http\Controllers;

use App\Support\SecretToken;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;

/**
 * Pengganti "php artisan schedule:run" untuk hosting yang cron-nya hanya bisa membuka URL
 * (Scheduled Tasks > Fetch a URL di Plesk HelioHost). Semua tugas terjadwal berjalan di proses ini.
 */
class CronController extends Controller
{
    public function __invoke(string $token): Response
    {
        SecretToken::abortUnlessMatches('ojekin.cron_token', $token);

        Artisan::call('schedule:run');

        return response('ok', 200, ['Content-Type' => 'text/plain']);
    }
}
