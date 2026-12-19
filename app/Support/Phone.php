<?php

namespace App\Support;

/** Aturan no. HP yang sama untuk daftar & ubah profil, di web dan API. */
final class Phone
{
    public const RULES = ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{8,20}$/'];

    public const MESSAGES = ['phone.regex' => 'No. HP hanya boleh angka, spasi, + atau - (8–20 karakter).'];
}
