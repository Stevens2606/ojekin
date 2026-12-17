<?php

namespace App\Support;

/** Format rupiah yang dipakai di mana-mana: "Rp 12.500" (minus: "-Rp 5.000"). */
final class Money
{
    public static function rupiah(int|float $amount): string
    {
        $amount = (int) round($amount);

        return ($amount < 0 ? '-' : '').'Rp '.number_format(abs($amount), 0, ',', '.');
    }
}
