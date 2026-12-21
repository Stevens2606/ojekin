# Rencana hosting Ojekin

Status: **pindah ke HelioHost (server Johnny: Plesk, PHP 8.3, tanpa SSH); belum di-deploy.** Serv00 belum aktif juga.

## Pilihan tempat (dicek 19 dan 21 Desember 2026)

Syarat: gratis, **tanpa kartu kredit**, **tanpa email kampus**, PHP 8.3, MySQL/MariaDB, cron.

| | HelioHost Johnny (utama) | Serv00 (cadangan) |
|---|---|---|
| Status | dipakai | email aktivasi belum datang |
| Syarat daftar | kuota harian, dibuka pukul 00.00 dan 12.00 UTC (07.00 dan 19.00 WIB) | ditinjau manual, sampai 72 jam |
| PHP | 5.6 sampai 8.3, dipilih di Plesk | 8.3 |
| Database | MariaDB | MySQL 8.0 |
| SSH | tidak ada | ada |
| Cron | Scheduled Tasks Plesk dalam chroot; dianjurkan **Fetch a URL** | ada |
| Batasan | 1 GB; beban CPU/memori harian dibatasi dan cron tiap menit disebut bisa membuat akun ditangguhkan; ditangguhkan kalau 30 hari tidak login | 3 GB; akun dihapus kalau 90 hari tidak login |

Tidak dipilih: **Azure for Students** (wajib email kampus), **alwaysdata Free** (wajib kartu kredit), **InfinityFree** (SSH dan cron tidak disebut), **Render Free** (tanpa MySQL, disk tidak permanen), **Railway Free** (tanpa cron). Kalau nanti siap membayar: DomaiNesia Nimbus Go, Rp 32.000/bulan.

Sumber: [HelioHost](https://heliohost.org/signup/) · [ketentuan HelioHost](https://heliohost.org/terms/) · [wiki komunitas: Johnny](https://flazepe.gitbook.io/heliohost/servers/virtual/johnny.md), [PHP](https://flazepe.gitbook.io/heliohost/features/php.md), [cron](https://flazepe.gitbook.io/heliohost/tutorials/plesk/cron-jobs), [penangguhan](https://flazepe.gitbook.io/heliohost/accounts/suspension-policy.md) · [Serv00](https://www.serv00.com/)

Wiki di atas buatan komunitas, bukan dokumen resmi HelioHost. Hal yang **belum dipastikan** dan perlu dicek di panel sendiri: Git dan Laravel Toolkit di Plesk, bisa tidaknya document root diganti, host database, sertifikat SSL, dan apakah `proc_open`/`exec` dimatikan.

## Yang disiapkan di kode untuk hosting tanpa SSH

| Masalah | Jalan keluarnya |
|---|---|
| Tidak bisa `composer install` di server | `scripts/paket-hosting.ps1` membuat `ojekin-hosting.zip` di laptop: kode dari commit terakhir + `vendor` tanpa paket dev, dicek terhadap PHP 8.3 |
| Tidak bisa `php artisan migrate`, `ojekin:buat-admin`, dan lainnya | halaman `/pasang/{OJEKIN_SETUP_TOKEN}`: hanya perintah di daftar tetap (status migrasi, migrasi, buat admin, akun demo, blokir demo, simpan/hapus cache, cek hosting). Halaman ini tidak memakai sesi atau cache database, jadi bisa dibuka sebelum migrasi pertama. 404 selama token kosong atau kurang dari 32 karakter. |
| Cron hanya bisa membuka URL | `/api/cron/{OJEKIN_CRON_TOKEN}` menjalankan scheduler. Tanpa sesi, maksimal 10 kali per menit, 404 tanpa token yang benar. |
| `proc_open`/`exec` mungkin mati | semua tugas terjadwal memakai `Schedule::call` dan berjalan di proses yang sama, termasuk pembatalan pesanan kedaluwarsa, giliran tawaran driver, tanda cron, dan penghapusan token reset password. Ini dijaga tes `HelioHostTest`. |
| Cron tiap menit berisiko ditangguhkan | cukup tiap 5 menit. Giliran tawaran driver dan pembatalan pesanan juga dijalankan setiap kali aplikasi penumpang/driver mengambil data, jadi selama ada yang membuka aplikasi, keduanya tetap tepat waktu. Cron hanya cadangan saat tidak ada yang membuka aplikasi. |

Jangan pakai `MAIL_MAILER=sendmail` di sini (sendmail butuh `proc_open`); pakai `smtp`.

## Langkah deploy di HelioHost

`DOMAIN` = alamat situs dari HelioHost (misalnya `nama.helioho.st`). Semua menu di bawah berada di Plesk.

### 1. Di laptop
1. Commit semua perubahan, lalu buat paket (butuh PHP 8.3 dan Composer):
   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\paket-hosting.ps1
   ```
   Hasilnya `ojekin-hosting.zip` (sekitar 9 MB) di folder proyek; berkas ini tidak ikut di-commit.
2. Buat isi `.env` dari `.env.production.example` (simpan di luar folder proyek, jangan di-commit):
   - `APP_KEY`: hasil `php artisan key:generate --show`
   - `APP_URL=https://DOMAIN`
   - `OJEKIN_CRON_TOKEN` dan `OJEKIN_SETUP_TOKEN`: dua token **berbeda** dari `php -r "echo bin2hex(random_bytes(24));"`
   - `OJEKIN_CRON_MINUTES=5`, kunci Midtrans **sandbox**, dan `DB_*` dari langkah 2.

### 2. Di Plesk
1. **PHP**: Dashboard > Dev Tools > PHP, pilih 8.3. Perubahannya bisa butuh sampai 2 jam.
2. **Database**: Databases > Add Database (MariaDB). Catat nama database, pengguna, password, dan host yang tertera di panel.
3. **Unggah**: File Manager, buka folder teratas langganan (satu tingkat di atas `httpdocs`). Unggah `ojekin-hosting.zip`, lalu Extract Files; hasilnya folder `ojekin`. Hapus zip-nya.
   Kalau File Manager hanya mengizinkan isi `httpdocs`, ekstrak ke `httpdocs/ojekin`.
4. **Document root**: Hosting Settings (atau Hosting & DNS > Hosting), isi document root `ojekin/public` (atau `httpdocs/ojekin/public`). **Wajib**: hanya folder `public` yang boleh terbuka dari web. Kalau document root tidak bisa diganti, jangan lanjut; tanyakan di forum HelioHost dulu.
5. **`.env`**: di File Manager, buat berkas `.env` di folder `ojekin` dan tempel isi dari langkah 1.2. Kalau bisa, ubah izinnya jadi 600. Pastikan `storage` dan `bootstrap/cache` bisa ditulis (755, atau ikuti panel).
6. **SSL**: SSL/TLS Certificates, pasang sertifikat gratis (Let's Encrypt) kalau tersedia. `APP_URL` dan `SESSION_SECURE_COOKIE=true` membutuhkan https.

### 3. Pemasangan tanpa terminal
Buka `https://DOMAIN/pasang/OJEKIN_SETUP_TOKEN`, lalu klik berurutan:
1. **Migrasi database**. Kalau gagal, pesan kesalahannya tampil di halaman (biasanya `DB_*` salah).
2. **Buat admin**, dengan email kamu. Password acak tampil **sekali**: simpan, lalu ganti di halaman Profil.
3. **Buat / pulihkan akun demo** (opsional, untuk pengunjung portofolio).
4. **Simpan cache config & rute**.

### 4. Cron
Scheduled Tasks > Add Task:
- Task type: **Fetch a URL**, URL `https://DOMAIN/api/cron/OJEKIN_CRON_TOKEN`
- Jadwal: tiap 5 menit (`*/5 * * * *`), sesuai `OJEKIN_CRON_MINUTES`
- Notifikasi: jangan kirim (supaya tidak ada email tiap 5 menit)

Jangan memilih tiap menit: menurut aturan HelioHost, cron yang terlalu sering menambah beban akun dan bisa membuat akun ditangguhkan.

### 5. Pemeriksaan dan menutup halaman pemasangan
1. Tunggu 10 menit, lalu klik **Cek kesiapan hosting** di halaman pemasangan. Jangan bagikan alamatnya sebelum semua syarat wajib lulus.
2. Kosongkan `OJEKIN_SETUP_TOKEN` di `.env`. Karena config sudah di-cache, halaman pemasangan masih terbuka: klik **Simpan cache** sekali lagi, lalu muat ulang halaman itu dan pastikan hasilnya 404.
3. Cek manual: `https://DOMAIN/.env` dan `https://DOMAIN/composer.json` harus 404. Lalu coba login, pesan, terima, dan isi saldo sandbox. Periksa juga `TRUSTED_PROXIES` (lihat di bawah).
4. Di dasbor Midtrans **sandbox**, isi Payment Notification URL: `https://DOMAIN/midtrans/notifikasi`
5. Aplikasi Android: `flutter build apk --release --dart-define=API_URL=https://DOMAIN --dart-define=DEMO=true`

Rutin: login ke Plesk **minimal tiap 30 hari** (batas HelioHost), dan unduh cadangan database sendiri (Databases > Export Dump).

### Cara lain: Git dan Laravel Toolkit
Kalau Plesk HelioHost menyediakan **Git** (clone `https://github.com/Stevens2606/ojekin.git` ke `ojekin`) **dan Laravel Toolkit** (bisa menjalankan `composer install` dan perintah artisan dari panel), keduanya bisa menggantikan zip dan halaman pemasangan. Ini **belum dipastikan tersedia** di Johnny. Git saja tidak cukup, karena `vendor` tidak ada di repo dan Composer tetap harus dijalankan di suatu tempat. Kalau Composer gagal di panel karena `proc_open`, kembali ke cara zip.

### Memperbarui versi
1. Cadangkan database (Databases > Export Dump).
2. Buat zip baru di laptop. Di File Manager, ekstrak ke folder sementara, lalu salin `.env` lama ke dalamnya. Ganti nama `ojekin` menjadi `ojekin-lama` dan folder baru menjadi `ojekin`, supaya berkas yang sudah dihapus tidak tertinggal.
3. Isi lagi `OJEKIN_SETUP_TOKEN`, lalu di halaman pemasangan klik **Hapus cache**, **Migrasi database**, dan **Simpan cache**. Setelah itu kosongkan tokennya seperti di langkah 5.2.
4. Kalau semua baik, hapus `ojekin-lama`.

## Kalau nanti memakai hosting dengan SSH (Serv00 dan lainnya)
Kode di luar folder situs, document root ke `ojekin/public`, lalu:
```bash
git clone https://github.com/Stevens2606/ojekin.git && cd ojekin
composer install --no-dev --optimize-autoloader
cp .env.production.example .env && chmod 600 .env && php artisan key:generate --force
php artisan migrate --force && php artisan ojekin:buat-admin email-kamu@contoh.com
php artisan ojekin:akun-demo && php artisan optimize
```
Cron: `cd ~/ojekin && php artisan schedule:run` (isi `OJEKIN_CRON_MINUTES` sesuai jaraknya), lalu `php artisan ojekin:cek-hosting`. Token cron dan pemasangan boleh dibiarkan kosong.

Semua tes sudah lulus di MariaDB 10.11 (19 Desember 2026). Untuk mengulang di database kosong:
`DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=ojekin_tes DB_USERNAME=root DB_PASSWORD= php artisan test` (isi database itu akan dihapus).

## Pengaman yang sudah ada di kode

| Hal | Di server publik |
|---|---|
| `APP_DEBUG` | `false` di `.env.production.example`; diperiksa `ojekin:cek-hosting` |
| Simulasi & isi saldo demo | mati kalau tidak diatur; `OJEKIN_SIMULATION=demo` hanya untuk akun demo |
| Akun contoh `db:seed` | tidak dibuat di production |
| Akun demo | tanpa admin; hanya bertemu akun demo, tidak pernah mendapat pesanan atau driver sungguhan; profil & password tidak bisa diubah; tutup dengan "Blokir akun demo" |
| Admin | dibuat dengan password acak |
| Halaman pemasangan & cron | token minimal 32 karakter, dibandingkan dengan `hash_equals`; 404 kalau salah atau kosong; tiap perintah dicatat di log; `ojekin:cek-hosting` mengingatkan kalau token pemasangan masih terisi |
| Proxy | hanya `127.0.0.1` yang dipercaya; atur `TRUSTED_PROXIES` sesuai hosting |
| Scheduler | semuanya di proses yang sama, tanpa proses yang hidup terus |

### Mengatur TRUSTED_PROXIES
Kalau hosting memakai proxy dan semua pengunjung tercatat dengan IP yang sama, batas percobaan login berlaku untuk semua orang sekaligus. Cek kolom `ip_address` di tabel `sessions` (phpMyAdmin di Plesk) dari dua jaringan berbeda. Kalau sama, isi `TRUSTED_PROXIES` dengan IP proxy itu, lalu klik **Simpan cache** di halaman pemasangan (token perlu diisi sebentar).
