<?php

return [
    /*
    | Fitur bantuan simulasi untuk tes & demo (driver "pindah" ke dekat pesanan,
    | jalan otomatis) dan isi saldo demo. OJEKIN_SIMULATION:
    | - true  : semua orang (laptop)
    | - demo  : hanya akun demo dari "php artisan ojekin:akun-demo" (server publik)
    | - false : tidak ada (bawaan di production)
    */
    'simulation' => env('OJEKIN_SIMULATION', env('APP_ENV', 'production') !== 'production'),

    // Tampilkan akun demo di halaman masuk.
    'demo_accounts' => (bool) env('OJEKIN_DEMO_ACCOUNTS', env('APP_ENV', 'production') !== 'production'),

    /*
    | Aturan pembatalan
    | - Gratis saat mencari driver & selama `free_minutes` setelah driver menerima.
    | - Gratis juga bila driver terlambat lebih dari `late_grace_minutes`
    |   dari perkiraan tiba di titik jemput.
    | - Selain itu kena `fee` yang ditambahkan ke pesanan berikutnya.
    | - Driver boleh membatalkan "penumpang tidak datang" setelah menunggu
    |   `wait_minutes` di titik jemput (penumpang kena biaya).
    */
    'cancel' => [
        'free_minutes' => (int) env('OJEKIN_CANCEL_FREE_MINUTES', 2),
        'fee' => (int) env('OJEKIN_CANCEL_FEE', 5000),
        'late_grace_minutes' => (int) env('OJEKIN_CANCEL_LATE_GRACE', 5),
        'wait_minutes' => (int) env('OJEKIN_WAIT_MINUTES', 5),
    ],

    /*
    | Kedaluwarsa
    | - Pesanan yang belum dapat driver setelah `search_minutes` dibatalkan otomatis tanpa biaya.
    | - Driver yang posisinya tidak diperbarui selama `driver_location_minutes` dianggap tidak online.
    */
    'expire' => [
        'search_minutes' => (int) env('OJEKIN_SEARCH_EXPIRE_MINUTES', 15),
        'driver_location_minutes' => (int) env('OJEKIN_DRIVER_LOCATION_MINUTES', 5),
    ],

    // Penugasan otomatis: lama satu driver boleh mempertimbangkan tawaran sebelum pindah ke driver berikutnya.
    'dispatch' => [
        'offer_seconds' => (int) env('OJEKIN_OFFER_SECONDS', 15),
    ],

    /*
    | Hosting tanpa SSH (docs/HOSTING.md). Token kosong = halamannya 404; minimal 32 karakter.
    | - cron_token  : /api/cron/{token}, dipanggil "Fetch a URL" di Scheduled Tasks Plesk.
    | - setup_token : /pasang/{token}, untuk migrasi & akun tanpa terminal. Kosongkan setelah selesai.
    | - cron_minutes: jarak cron yang diatur di panel, dipakai ojekin:cek-hosting.
    */
    'cron_token' => env('OJEKIN_CRON_TOKEN'),
    'setup_token' => env('OJEKIN_SETUP_TOKEN'),
    'cron_minutes' => max(1, (int) env('OJEKIN_CRON_MINUTES', 1)),

    // Pembayaran: komisi aplikasi dari tarif perjalanan & batas isi saldo.
    'payment' => [
        'commission_percent' => (int) env('OJEKIN_COMMISSION_PERCENT', 10),
        // Driver yang minusnya melewati ini tidak bisa menerima pesanan tunai (OjekinPay tetap bisa).
        'driver_max_debt' => (int) env('OJEKIN_DRIVER_MAX_DEBT', 50000),
        'topup_min' => 10000,
        'topup_max' => 1000000,
    ],
];
