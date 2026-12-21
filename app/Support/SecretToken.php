<?php

namespace App\Support;

/** Token rahasia dari .env untuk halaman yang tidak memakai login (cron & pemasangan). */
class SecretToken
{
    public const MIN_LENGTH = 32;

    /** Benar hanya kalau token di config terisi, cukup panjang, dan sama persis dengan yang dikirim. */
    public static function matches(string $configKey, string $given): bool
    {
        $expected = (string) config($configKey);

        return strlen($expected) >= self::MIN_LENGTH && hash_equals($expected, $given);
    }

    /** Hentikan dengan 404 supaya keberadaan halamannya tidak terlihat. */
    public static function abortUnlessMatches(string $configKey, string $given): void
    {
        abort_unless(self::matches($configKey, $given), 404);
    }
}
