# Rencana hosting Ojekin

Status: **persiapan selesai, belum di-deploy; menunggu email aktivasi Serv00.**

## Pilihan tempat (dicek 19 Desember 2026)

Syarat: gratis, **tanpa kartu kredit**, **tanpa email kampus**, PHP 8.3, MySQL/MariaDB, cron.

| | Serv00 (utama) | HelioHost Johnny (cadangan) |
|---|---|---|
| Kartu kredit | tidak disebut di formulir; semua layanan dinyatakan gratis | tidak disebut |
| Syarat daftar | ditinjau manual, sampai 72 jam; pendaftar dibatasi kuota | kuota harian, dibuka 2x sehari |
| PHP 8.3 | ya (bawaan) | "PHP 8", versi persisnya tidak tertulis |
| Database | MySQL 8.0 | MariaDB |
| SSH | ya | tidak tertulis |
| Cron | ya; contoh resminya tiap 2 menit, jarak minimum tidak tertulis | ya |
| Batasan | 3 GB, 512 MB RAM, 15 proses; akun dihapus kalau 90 hari tidak login ke panel/SSH | 1 GB; ditangguhkan kalau 30 hari tidak login |

Kalau Serv00 gagal, sebelum pindah ke HelioHost pastikan dulu PHP-nya minimal 8.3 dan ada SSH. Tanpa SSH, langkah deploy di bawah harus diubah.

Tidak dipilih:
- **Azure for Students**: wajib mahasiswa aktif dengan email kampus.
- **alwaysdata Free**: wajib validasi kartu kredit.
- **InfinityFree**: SSH dan cron tidak disebut di situs resminya.
- **Render Free**: tanpa MySQL, disk tidak permanen. **Railway Free**: cron tidak tersedia.

Kalau nanti siap membayar: DomaiNesia Nimbus Go, Rp 32.000/bulan (pastikan dulu PHP 8.3 dan cron tiap menit).

Sumber: [Serv00](https://www.serv00.com/) · [ketentuan Serv00](https://www.serv00.com/terms-of-service) · [dokumentasi Serv00](https://docs.serv00.com/) · [Azure for Students](https://azure.microsoft.com/en-us/free/students/) · [HelioHost](https://heliohost.org/signup/) · [Render](https://render.com/docs/free) · [Railway](https://docs.railway.com/reference/pricing/free-trial)

## Langkah deploy di Serv00

Semua tes sudah lulus di MariaDB 10.11 (19 Desember 2026), belum di MySQL 8.0 yang dipakai Serv00. Untuk mengulang di database kosong:
`DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=ojekin_tes DB_USERNAME=root DB_PASSWORD= php artisan test` (isi database itu akan dihapus).

`LOGIN` = nama akun, `X` = nomor server, keduanya dari email aktivasi.

1. Daftar di https://www.serv00.com/register-account/ dan tunggu email aktivasi.
2. Masuk: `ssh LOGIN@sX.serv00.com`, lalu cek `php -v`, `composer --version`, `git --version`.
3. Buat database (panel DevilWEB, atau `devil mysql db add NAMA LOGIN_DB`). Host database: `mysqlX.serv00.com`.
4. Pasang kode di luar folder situs, supaya `.env` tidak pernah bisa dibuka dari web:
   ```bash
   cd ~ && git clone https://github.com/Stevens2606/ojekin.git && cd ojekin
   composer install --no-dev --optimize-autoloader
   cp .env.production.example .env && chmod 600 .env
   php artisan key:generate --force
   ```
5. Isi `.env`: `APP_URL=https://LOGIN.serv00.net`, `DB_*`, kunci Midtrans **sandbox**.
6. Siapkan data:
   ```bash
   php artisan migrate --force
   php artisan ojekin:buat-admin email-kamu@contoh.com
   php artisan ojekin:akun-demo       # opsional, untuk pengunjung portofolio
   php artisan optimize
   ```
7. Arahkan `~/domains/LOGIN.serv00.net/public_html` ke `~/ojekin/public` dengan symlink. Cara ini **tidak tertulis di dokumentasi Serv00**, jadi dicoba dulu. Kalau ditolak, hanya isi `public/` yang disalin ke `public_html` dan `index.php`-nya disesuaikan; jangan menyalin seluruh proyek ke sana.
8. Pasang sertifikat Let's Encrypt lewat panel (SSL > WWW websites), lalu `devil www options LOGIN.serv00.net sslonly on`.
9. Cron tiap menit (atau tiap 2 menit kalau ditolak): `cd ~/ojekin && php artisan schedule:run`
10. Tunggu 3 menit, lalu `php artisan ojekin:cek-hosting`. Jangan bagikan alamatnya sebelum lulus.
11. Cek manual: `https://LOGIN.serv00.net/.env` harus 404, login, pesan, terima, isi saldo sandbox, dan `TRUSTED_PROXIES` (lihat di bawah).
12. Di dasbor Midtrans **sandbox**, isi Payment Notification URL: `https://LOGIN.serv00.net/midtrans/notifikasi`
13. Aplikasi Android: `flutter build apk --release --dart-define=API_URL=https://LOGIN.serv00.net --dart-define=DEMO=true`

Rutin: login ke panel atau SSH minimal tiap bulan (batasnya 90 hari), dan unduh cadangan database sendiri karena Serv00 tidak menjaminnya.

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
