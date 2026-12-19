<?php

return [
    /*
    | Proxy yang header X-Forwarded-* nya dipercaya (alamat asli pengunjung & https).
    | Bawaan hanya laptop/server ini sendiri, cukup untuk Cloudflare Tunnel & ngrok.
    | Di hosting: isi IP/CIDR proxy-nya. "*" hanya aman kalau server tidak bisa
    | diakses langsung tanpa lewat proxy, karena header itu bisa dipalsukan.
    */
    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),
];
