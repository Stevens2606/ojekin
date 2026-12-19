<?php

namespace App\Support;

class Asset
{
    /** URL file di public/ dengan versi dari waktu ubahnya, supaya browser tidak memakai file lama dari cache. */
    public static function url(string $path): string
    {
        $file = public_path($path);

        return asset($path).(is_file($file) ? '?v='.filemtime($file) : '');
    }
}
