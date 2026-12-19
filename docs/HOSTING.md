# Rencana hosting Ojekin

Status: **persiapan selesai, belum di-deploy.**

## Pilihan tempat (dicek 19 Desember 2026)

| | alwaysdata Free | DomaiNesia Nimbus Go | VPS (DomaiNesia Cloud VPS Lite) | Laravel Cloud Starter |
|---|---|---|---|---|
| Biaya | Rp 0 | Rp 32.000/bulan | Rp 48.000/bulan | US$5/bulan + pemakaian |
| PHP 8.3 | ya | tertulis "8.x", tanyakan dulu | pasang sendiri | ya |
| Database | MariaDB, SQLite | MySQL, SQLite | bebas | MySQL terpisah (disk tidak permanen, jadi bukan SQLite) |
| SSH | ya | ya | ya (root) | tidak perlu |
| Cron tiap menit | ya | ada cron, jarak minimum tidak tertulis | ya | ya |
| Domain sendiri | tidak (`nama.alwaysdata.net`) | ya | ya | ya |
| Batasan | 1 GB disk, 256 MB RAM, nonkomersial, harus login ke panel tiap 120 hari | - | keamanan & pembaruan server diurus sendiri | tagihan mengikuti pemakaian |

**Saran: mulai dari alwaysdata Free dengan MariaDB.** Kalau butuh domain sendiri, pindah ke hosting berbayar yang memastikan PHP 8.3, SSH, dan cron tiap menit.

MariaDB/MySQL dipilih karena saldo memakai `lockForUpdate()`, yang tidak berpengaruh di SQLite. SQLite tetap cukup untuk demo kecil.

Sumber: [harga alwaysdata](https://help.alwaysdata.com/en/docs/admin-billing/billing/public-cloud-prices/) · [cron alwaysdata](https://help.alwaysdata.com/en/docs/web-hosting/tasks/) · [hosting DomaiNesia](https://www.domainesia.com/hosting/) · [harga Laravel Cloud](https://laravel.com/cloud/docs/pricing)

## Langkah deploy

Semua tes sudah lulus di MariaDB 10.11 (19 Desember 2026). Untuk mengulang di database kosong:
`DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=ojekin_tes DB_USERNAME=root DB_PASSWORD= php artisan test` (isi database itu akan dihapus).

1. Buat akun hosting, database MariaDB, dan akses SSH. Pilih PHP 8.3.
2. Di server lewat SSH:
   ```bash
   git clone https://github.com/Stevens2606/ojekin.git && cd ojekin
   composer install --no-dev --optimize-autoloader
   cp .env.production.example .env    # lalu isi APP_URL, DB_*, Midtrans sandbox, MAIL_*
   chmod 600 .env
   php artisan key:generate --force
   php artisan migrate --force
   php artisan ojekin:buat-admin email-kamu@contoh.com
   php artisan ojekin:akun-demo       # opsional, untuk pengunjung portofolio
   php artisan optimize
   ```
3. Arahkan folder situs ke **`ojekin/public`**, bukan `ojekin`. Kalau salah, `.env` bisa terbuka ke publik.
4. Pasang cron tiap menit: `cd /path/ojekin && php artisan schedule:run`
5. Tunggu 2 menit, lalu jalankan `php artisan ojekin:cek-hosting`. Jangan bagikan alamatnya sebelum lulus.
6. Cek manual: `https://alamat/.env` harus 404, login, pesan, terima, isi saldo sandbox, dan `TRUSTED_PROXIES` (lihat di bawah).
7. Di dasbor Midtrans **sandbox**, isi Payment Notification URL: `https://alamat/midtrans/notifikasi`
8. Aplikasi Android: `flutter build apk --release --dart-define=API_URL=https://alamat --dart-define=DEMO=true`

### Memperbarui versi
```bash
php artisan down
git pull && composer install --no-dev --optimize-autoloader
php artisan migrate --force && php artisan optimize
php artisan up
```
Cadangkan database sebelum `migrate`.

## Pengaman yang sudah ada di kode

| Hal | Di server publik |
|---|---|
| `APP_DEBUG` | `false` di `.env.production.example`; diperiksa `ojekin:cek-hosting` |
| Simulasi & isi saldo demo | mati kalau tidak diatur; `OJEKIN_SIMULATION=demo` hanya untuk akun demo |
| Akun contoh `db:seed` | tidak dibuat di production |
| Akun demo | tanpa admin; hanya bertemu akun demo, tidak pernah mendapat pesanan atau driver sungguhan; profil & password tidak bisa diubah; tutup dengan `ojekin:akun-demo --blokir` |
| Admin | `ojekin:buat-admin`, password acak |
| Proxy | hanya `127.0.0.1` yang dipercaya; atur `TRUSTED_PROXIES` sesuai hosting |
| Scheduler | selesai tiap menit, tidak ada proses yang hidup terus |

### Mengatur TRUSTED_PROXIES
Kalau hosting memakai proxy dan semua pengunjung tercatat dengan IP yang sama, batas percobaan login berlaku untuk semua orang sekaligus. Cek kolom `ip_address` di tabel `sessions` dari dua jaringan berbeda. Kalau sama, isi `TRUSTED_PROXIES` dengan IP proxy itu, lalu `php artisan optimize`.
